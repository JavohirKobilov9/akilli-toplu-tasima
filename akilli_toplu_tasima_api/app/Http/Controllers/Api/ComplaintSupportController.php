<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Support\ComplaintInsights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Benzer şikayet bulma, "Ben de yaşıyorum" desteği ve kategori önerisi.
class ComplaintSupportController extends Controller
{
    // Yazılmakta olan şikayete benzeyen açık şikayetler: aynı hat ve kategori, son 30 gün.
    // Aynı durak ya da ~300 m yakındaki kayıtlar önce gelir.
    public function similar(Request $request)
    {
        $v = $request->validate([
            'line_id' => 'required|integer',
            'category' => 'required|string|max:100',
            'stop_id' => 'nullable|integer',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);
        $userId = (int) $request->user()->id;

        $items = Complaint::with(['line:id,code,name', 'stop:id,name'])
            ->publiclyListed()
            ->whereIn('complaints.status', ['Beklemede', 'İnceleniyor'])
            ->where('complaints.line_id', $v['line_id'])
            ->where('complaints.category', $v['category'])
            ->where('complaints.created_at', '>=', now()->subDays(30))
            ->where(fn ($q) => $q->whereNull('complaints.user_id')->orWhere('complaints.user_id', '!=', $userId))
            ->withCount('supporters')
            ->latest()
            ->limit(30)
            ->get();

        $distance = function (Complaint $c) use ($v): ?int {
            if (!isset($v['latitude'], $v['longitude']) || $c->latitude === null || $c->longitude === null) {
                return null;
            }
            $r = 6371000;
            $dLat = deg2rad($c->latitude - $v['latitude']);
            $dLon = deg2rad($c->longitude - $v['longitude']);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($v['latitude'])) * cos(deg2rad($c->latitude)) * sin($dLon / 2) ** 2;

            return (int) round(2 * $r * asin(min(1, sqrt($a))));
        };
        $mine = DB::table('complaint_supports')->where('user_id', $userId)
            ->whereIn('complaint_id', $items->pluck('id'))->pluck('complaint_id')->all();

        $data = $items->map(function (Complaint $c) use ($v, $distance, $mine) {
            $meters = $distance($c);
            $sameStop = isset($v['stop_id']) && (int) $c->stop_id === (int) $v['stop_id'];

            return [
                'id' => $c->id,
                'title' => $c->title,
                'description' => mb_strimwidth((string) $c->description, 0, 140, '…'),
                'status' => $c->status,
                'created_at' => $c->created_at?->toIso8601String(),
                'stop_name' => $c->getRelationValue('stop')?->name,
                'same_stop' => $sameStop,
                'distance_m' => $meters,
                'support_count' => (int) $c->supporters_count,
                'supported_by_me' => in_array($c->id, $mine, true),
                'near' => $sameStop || ($meters !== null && $meters <= 300),
            ];
        })
            ->sortBy([fn ($a, $b) => $b['near'] <=> $a['near'], fn ($a, $b) => $b['support_count'] <=> $a['support_count']])
            ->take(5)
            ->values();

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function store(Request $request, Complaint $complaint)
    {
        $user = $request->user();
        abort_if($user->isAdmin(), 403, 'Personel hesabıyla şikayet desteklenemez.');
        abort_unless($complaint->isVisibleTo($user), 404);
        abort_if($complaint->user_id !== null && (int) $complaint->user_id === (int) $user->id, 422, 'Kendi şikayetinizi destekleyemezsiniz.');
        abort_if($complaint->isClosed() || $complaint->status === 'Reddedildi', 422, 'Bu şikayet artık desteklenemez.');

        DB::table('complaint_supports')->insertOrIgnore([
            'complaint_id' => $complaint->id, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->state($complaint, (int) $user->id);
    }

    public function destroy(Request $request, Complaint $complaint)
    {
        DB::table('complaint_supports')->where('complaint_id', $complaint->id)->where('user_id', $request->user()->id)->delete();

        return $this->state($complaint, (int) $request->user()->id);
    }

    public function suggestCategory(Request $request)
    {
        $v = $request->validate(['text' => 'nullable|string|max:2000']);

        return response()->json(['success' => true, 'data' => ComplaintInsights::suggestCategory($v['text'] ?? '')]);
    }

    private function state(Complaint $complaint, int $userId)
    {
        return response()->json(['success' => true, 'data' => [
            'support_count' => DB::table('complaint_supports')->where('complaint_id', $complaint->id)->count(),
            'supported_by_me' => DB::table('complaint_supports')->where('complaint_id', $complaint->id)->where('user_id', $userId)->exists(),
        ]]);
    }
}
