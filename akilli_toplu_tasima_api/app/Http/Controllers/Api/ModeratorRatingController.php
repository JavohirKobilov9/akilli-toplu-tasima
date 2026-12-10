<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\ComplaintMessage;
use App\Models\ModeratorRating;
use App\Models\User;
use App\Support\ModeratorPerformance;
use App\Support\ProfanityFilter;
use Illuminate\Http\Request;

/**
 * Çözüm puanı: şikayet sahibi, çözümü kapanan şikayetine 1-5 puan verir. Puan, çözen görevliye yazılır.
 */
class ModeratorRatingController extends Controller
{
    // Şikayet sahibinin puanlama durumu.
    public function show(Request $request, Complaint $complaint)
    {
        $this->ensureOwner($request, $complaint);

        return $this->state($complaint);
    }

    public function store(Request $request, Complaint $complaint)
    {
        $this->ensureOwner($request, $complaint);

        $validated = $request->validate([
            'score' => 'required|integer|between:1,5',
            'comment' => 'nullable|string|max:500',
        ], [
            'score.required' => 'Bir puan seçin.',
            'score.between' => 'Puan 1 ile 5 arasında olmalı.',
        ]);
        $comment = filled($validated['comment'] ?? null) ? trim($validated['comment']) : null;

        if ($comment !== null && ProfanityFilter::contains($comment)) {
            return response()->json([
                'success' => false,
                'message' => 'Yorumunuzda uygun olmayan ifadeler bulunmaktadır. Lütfen düzenleyiniz.',
            ], 422);
        }

        $rating = ModeratorRating::firstOrNew(['complaint_id' => $complaint->id]);
        $moderatorId = $rating->moderator_id ?? $this->moderatorToRate($complaint);
        if (!$complaint->isClosed() || $moderatorId === null) {
            return response()->json([
                'success' => false,
                'message' => 'Puan verebilmek için şikayetinizin çözülmüş ve kapanmış olması gerekir.',
            ], 422);
        }
        if (!$rating->exists) {
            $rating->moderator_id = $moderatorId;
            $rating->user_id = $request->user()->id;
        }
        $rating->score = $validated['score'];
        $rating->comment = $comment;
        $rating->save();

        return $this->state($complaint);
    }

    // Moderatörün kendi puan özeti, rozetleri ve değerlendirmeleri (en çok 200; sıralama/süzme istemcide).
    // Bu listede kimin ve hangi şikayet için puan verdiği yer almaz (yorumlar yalnızca burada görünür).
    public function mine(Request $request)
    {
        $id = (int) $request->user()->id;

        $recent = ModeratorRating::where('moderator_id', $id)
            ->latest('updated_at')
            ->limit(200)
            ->get()
            ->map(fn (ModeratorRating $r) => [
                'score' => $r->score,
                'comment' => $r->comment,
                // Gün düzeyinde tarih: saat, mesaj saatleriyle eşleştirilip kişi bulunmasın diye verilmez.
                'rated_on' => $r->updated_at?->toDateString(),
            ])
            // Aynı günün kayıtları sıraya göre de eşleştirilemesin.
            ->shuffle()
            ->sortByDesc('rated_on')
            ->values();

        return response()->json([
            'success' => true,
            'data' => ModeratorPerformance::summary($id) + ['recent' => $recent],
        ]);
    }

    // Başyönetici: bütün moderatörlerin özeti.
    public function overview(Request $request)
    {
        abort_unless($request->user()->role === 'super_admin', 403, 'Bu işlem yalnızca başyönetici içindir.');

        // Başyönetici değerlendirmenin kime, kimden ve hangi şikayet için olduğunu görür.
        $data = User::where('role', 'admin')->orderBy('name')->get(['id', 'name', 'disabled_at'])
            ->map(fn (User $m) => ['id' => $m->id, 'name' => $m->name, 'active' => $m->disabled_at === null]
                + ModeratorPerformance::summary((int) $m->id)
                + ['recent' => $this->detailedRatings((int) $m->id)]);

        return response()->json(['success' => true, 'data' => $data]);
    }

    private function detailedRatings(int $moderatorId)
    {
        return ModeratorRating::with(['complaint:id,title'])
            ->where('moderator_id', $moderatorId)
            ->latest('updated_at')
            ->limit(200)
            ->get()
            ->map(fn (ModeratorRating $r) => [
                'complaint_id' => $r->complaint_id,
                'complaint_title' => $r->complaint?->title,
                'user_name' => User::whereKey($r->user_id)->value('name') ?? 'Silinmiş kullanıcı',
                'score' => $r->score,
                'comment' => $r->comment,
                'rated_at' => $r->updated_at,
            ]);
    }

    private function ensureOwner(Request $request, Complaint $complaint): void
    {
        abort_unless(
            !$request->user()->isAdmin() && (int) $complaint->user_id === (int) $request->user()->id,
            403,
            'Yalnızca şikayet sahibi puan verebilir.'
        );
    }

    // Çözen görevli; eski kayıtlarda yoksa ilgilenen moderatör, o da yoksa son yazan görevli.
    private function moderatorToRate(Complaint $complaint): ?int
    {
        $id = $complaint->resolved_by
            ?? $complaint->moderator_id
            ?? ComplaintMessage::where('complaint_id', $complaint->id)
                ->where('sender_role', 'staff')->whereNotNull('sender_id')->latest('id')->value('sender_id');

        return $id === null ? null : (int) $id;
    }

    private function state(Complaint $complaint)
    {
        $rating = ModeratorRating::where('complaint_id', $complaint->id)->first();
        $moderatorId = $rating?->moderator_id ?? $this->moderatorToRate($complaint);

        $moderator = null;
        if ($moderatorId !== null) {
            // Vatandaşa yalnızca kazanılan rozetlerin adı gösterilir.
            $moderator = [
                'name' => User::whereKey($moderatorId)->value('name') ?? 'Moderatör',
                'badges' => collect(ModeratorPerformance::summary((int) $moderatorId)['badges'])
                    ->where('earned', true)->pluck('name')->values(),
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'can_rate' => $complaint->isClosed() && $moderatorId !== null,
                'rating' => $rating ? ['score' => $rating->score, 'comment' => $rating->comment] : null,
                'moderator' => $moderator,
            ],
        ]);
    }
}
