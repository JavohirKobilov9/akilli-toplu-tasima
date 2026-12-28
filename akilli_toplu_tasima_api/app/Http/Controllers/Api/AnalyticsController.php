<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Personel analizi: zaman içinde gelen/çözülen şikayet trendi ve
 * hat / kategori bazında ortalama çözüm süresi.
 *
 * GET /api/admin/analytics?days=7|30|90|365
 *  - 7 ve 30 günde günlük, 90 ve 365 günde haftalık gruplanır.
 *  - Çözüm süresi: şikayetin yazılmasından personelin "Çözüldü" yapmasına kadar geçen süre
 *    (vatandaş onayı beklenenler dahil). Pencere, çözülme tarihine göre uygulanır.
 */
class AnalyticsController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate(['days' => 'nullable|integer|in:7,30,90,365']);
        $days = (int) ($validated['days'] ?? 30);
        $weekly = $days > 30;
        // Günler Türkiye saatine göre ayrılır (sunucu UTC çalışır).
        $tz = 'Europe/Istanbul';
        $now = now($tz);
        $start = $now->copy()->subDays($days - 1)->startOfDay();
        if ($weekly) {
            $start = $start->startOfWeek();
        }

        // Asistan talepleri şikayet istatistiğine katılmaz.
        $all = Complaint::where('is_support_request', false)->with('line:id,code,name')->get([
            'id', 'line_id', 'vehicle_plate', 'category', 'status', 'resolution_state', 'resolved_at', 'created_at', 'updated_at',
        ]);
        $solvedAt = fn (Complaint $c) => $c->status === 'Çözüldü' ? ($c->resolved_at ?? $c->updated_at) : null;

        $created = $all->filter(fn (Complaint $c) => $c->created_at && $c->created_at->gte($start));
        $resolved = $all->filter(function (Complaint $c) use ($solvedAt, $start) {
            $at = $solvedAt($c);
            return $at && $at->gte($start);
        });
        $hours = fn (Complaint $c) => max(0, $c->created_at->diffInMinutes($solvedAt($c)) / 60);

        // Trend: boş günler/haftalar da 0 olarak döner.
        $bucket = function (Carbon $d) use ($weekly, $tz) {
            $local = $d->copy()->setTimezone($tz);
            return $weekly ? $local->startOfWeek()->toDateString() : $local->toDateString();
        };
        $trend = [];
        for ($d = $start->copy(); $d->lte($now); $weekly ? $d->addWeek() : $d->addDay()) {
            $trend[$bucket($d)] = ['date' => $bucket($d), 'created' => 0, 'resolved' => 0];
        }
        foreach ($created as $c) {
            $key = $bucket($c->created_at);
            if (isset($trend[$key])) {
                $trend[$key]['created']++;
            }
        }
        foreach ($resolved as $c) {
            $key = $bucket($solvedAt($c));
            if (isset($trend[$key])) {
                $trend[$key]['resolved']++;
            }
        }

        $open = $all->whereIn('status', ['Beklemede', 'İnceleniyor']);
        $oldestOpen = $open->min('created_at');

        return response()->json([
            'success' => true,
            'data' => [
                'days' => $days,
                'grouping' => $weekly ? 'week' : 'day',
                'summary' => [
                    'created' => $created->count(),
                    'resolved' => $resolved->count(),
                    'average_resolution_days' => $this->avgDays($resolved, $hours),
                    'median_resolution_days' => $this->medianDays($resolved, $hours),
                    'open_now' => $open->count(),
                    'oldest_open_days' => $oldestOpen ? (int) floor(Carbon::parse($oldestOpen)->diffInHours($now) / 24) : null,
                ],
                'trend' => array_values($trend),
                'resolution_by_line' => $this->groupStats(
                    $resolved, $open, $hours,
                    fn (Complaint $c) => $c->line?->code ?? 'Hat yok',
                    fn (Complaint $c) => $c->line?->name,
                ),
                // Dönemde en çok şikayet alan araçlar (plaka yazılmış şikayetler).
                'complaints_by_vehicle' => $this->vehicleStats($created),
                'resolution_by_category' => $this->groupStats(
                    $resolved, $open, $hours,
                    fn (Complaint $c) => $c->category ?: 'Diğer',
                    fn () => null,
                ),
            ],
        ]);
    }

    // Plaka başına dönemdeki şikayet sayısı ve şu an açık olanlar; en çok şikayet alan üstte, ilk 10.
    private function vehicleStats(Collection $created): array
    {
        return $created->filter(fn (Complaint $c) => $c->vehicle_plate !== null)
            ->groupBy('vehicle_plate')
            ->map(fn (Collection $items, string $plate) => [
                'plate' => \App\Support\VehiclePlate::format($plate),
                'complaints' => $items->count(),
                'open' => $items->whereIn('status', ['Beklemede', 'İnceleniyor'])->count(),
                'lines' => $items->map(fn (Complaint $c) => $c->line?->code)->filter()->unique()->values()->all(),
            ])
            ->sortBy([fn ($a, $b) => $b['complaints'] <=> $a['complaints'], fn ($a, $b) => $a['plate'] <=> $b['plate']])
            ->take(10)
            ->values()
            ->all();
    }

    private function avgDays(Collection $items, callable $hours): ?float
    {
        return $items->isEmpty() ? null : round($items->map($hours)->avg() / 24, 1);
    }

    private function medianDays(Collection $items, callable $hours): ?float
    {
        return $items->isEmpty() ? null : round($items->map($hours)->median() / 24, 1);
    }

    // Grup başına: çözülen sayısı, ortalama çözüm süresi (gün) ve şu an açık olan sayısı.
    // En yavaş çözülen grup en üstte.
    private function groupStats(Collection $resolved, Collection $open, callable $hours, callable $key, callable $name): array
    {
        $rows = [];
        foreach ($resolved->groupBy($key) as $k => $items) {
            $rows[$k] = [
                'key' => (string) $k,
                'name' => $name($items->first()),
                'resolved' => $items->count(),
                'average_days' => $this->avgDays($items, $hours),
                'open' => 0,
            ];
        }
        foreach ($open->groupBy($key) as $k => $items) {
            $rows[$k] ??= ['key' => (string) $k, 'name' => $name($items->first()), 'resolved' => 0, 'average_days' => null, 'open' => 0];
            $rows[$k]['open'] = $items->count();
        }

        return collect($rows)
            ->sortBy([fn ($a, $b) => ($b['average_days'] ?? -1) <=> ($a['average_days'] ?? -1), fn ($a, $b) => $a['key'] <=> $b['key']])
            ->values()
            ->all();
    }
}
