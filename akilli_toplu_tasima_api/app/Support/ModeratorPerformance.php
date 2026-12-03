<?php

namespace App\Support;

use App\Models\Complaint;
use App\Models\ComplaintMessage;
use App\Models\ModeratorRating;

/**
 * Moderatörün puan özeti ve rozetleri. Hiçbir şey saklanmaz; her seferinde kayıtlardan hesaplanır.
 * Eşikleri değiştirmek için aşağıdaki sabitleri düzenlemek yeterlidir.
 */
class ModeratorPerformance
{
    // Memnuniyet rozetleri: [anahtar, ad, en az değerlendirme, en az ortalama]
    private const SATISFACTION = [
        ['bronze', 'Bronz Memnuniyet', 3, 3.5],
        ['silver', 'Gümüş Memnuniyet', 6, 4.0],
        ['gold', 'Altın Memnuniyet', 10, 4.5],
    ];

    private const SOLVER_MIN = 5;          // vatandaşın onayladığı çözüm sayısı
    private const FAST_MIN_CHATS = 5;      // yanıtlanan konuşma sayısı
    private const FAST_MAX_HOURS = 24;     // ortalama ilk yanıt süresi

    public static function summary(int $moderatorId): array
    {
        $scores = ModeratorRating::where('moderator_id', $moderatorId)->pluck('score');
        $count = $scores->count();
        $average = $count > 0 ? round($scores->avg(), 1) : null;

        $distribution = [];
        foreach ([5, 4, 3, 2, 1] as $score) {
            $distribution[] = ['score' => $score, 'count' => $scores->filter(fn ($s) => (int) $s === $score)->count()];
        }

        $solved = Complaint::where('moderator_id', $moderatorId)->where('resolution_state', 'confirmed')->count();
        [$chats, $hours] = self::responseTime($moderatorId);

        $badges = [
            self::badge('first', 'İlk Değerlendirme', 'İlk puanını al.', $count >= 1, "{$count}/1 değerlendirme"),
        ];
        foreach (self::SATISFACTION as [$key, $name, $min, $minAverage]) {
            $badges[] = self::badge(
                $key,
                $name,
                "En az {$min} değerlendirme ve ortalama en az " . number_format($minAverage, 1, ',', '') . '.',
                $count >= $min && $average >= $minAverage,
                min($count, $min) . "/{$min} değerlendirme, ortalama " . ($average === null ? '-' : number_format($average, 1, ',', ''))
            );
        }
        $badges[] = self::badge(
            'solver',
            'Çözüm Ustası',
            'Vatandaşın onayladığı en az ' . self::SOLVER_MIN . ' çözüm.',
            $solved >= self::SOLVER_MIN,
            min($solved, self::SOLVER_MIN) . '/' . self::SOLVER_MIN . ' onaylı çözüm'
        );
        $badges[] = self::badge(
            'fast',
            'Hızlı Yanıt',
            'En az ' . self::FAST_MIN_CHATS . ' konuşmada ortalama ilk yanıt ' . self::FAST_MAX_HOURS . ' saatten kısa.',
            $chats >= self::FAST_MIN_CHATS && $hours <= self::FAST_MAX_HOURS,
            min($chats, self::FAST_MIN_CHATS) . '/' . self::FAST_MIN_CHATS . ' konuşma'
                . ($hours === null ? '' : ', ortalama ' . number_format($hours, 1, ',', '') . ' saat')
        );

        return [
            'rating_count' => $count,
            'average' => $average,
            'distribution' => $distribution,
            'confirmed_resolutions' => $solved,
            'average_first_reply_hours' => $hours,
            'badges' => $badges,
        ];
    }

    private static function badge(string $key, string $name, string $description, bool $earned, string $progress): array
    {
        return compact('key', 'name', 'description', 'earned', 'progress');
    }

    // Vatandaşın ilk mesajından, bu moderatörün ona yazdığı ilk yanıta kadar geçen ortalama süre.
    private static function responseTime(int $moderatorId): array
    {
        $complaintIds = ComplaintMessage::where('sender_id', $moderatorId)
            ->where('sender_role', 'staff')->distinct()->pluck('complaint_id');

        $messages = ComplaintMessage::whereIn('complaint_id', $complaintIds)
            ->orderBy('id')->get(['complaint_id', 'sender_id', 'sender_role', 'created_at'])
            ->groupBy('complaint_id');

        $durations = [];
        foreach ($messages as $thread) {
            $asked = $thread->firstWhere('sender_role', 'user');
            if ($asked === null) {
                continue;
            }
            $reply = $thread->first(fn ($m) => $m->sender_role === 'staff' && $m->created_at >= $asked->created_at);
            if ($reply !== null && (int) $reply->sender_id === $moderatorId) {
                $durations[] = $asked->created_at->diffInMinutes($reply->created_at) / 60;
            }
        }

        $count = count($durations);

        return [$count, $count > 0 ? round(array_sum($durations) / $count, 1) : null];
    }
}
