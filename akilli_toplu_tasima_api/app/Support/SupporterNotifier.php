<?php

namespace App\Support;

use App\Models\Complaint;
use App\Models\ComplaintNotification;
use App\Services\FirebasePushService;
use Illuminate\Support\Facades\DB;

// "Ben de yaşıyorum" diyerek şikayeti destekleyenlere çözüm haberi.
// Çözüm kesinleşince çağrılır (şikayet sahibi onaylayınca ya da onay süresi dolunca);
// şikayet sahibi "devam ediyor" derse destekleyenlere yanlış haber gitmesin diye
// personelin "Çözüldü" demesi tek başına yetmez.
class SupporterNotifier
{
    /** @return int bildirim gönderilen destekçi sayısı */
    public static function resolved(Complaint $complaint): int
    {
        $supporters = DB::table('complaint_supports')
            ->join('users', 'users.id', '=', 'complaint_supports.user_id')
            ->where('complaint_supports.complaint_id', $complaint->id)
            ->where('users.role', 'user')
            ->whereNull('users.disabled_at')
            ->when($complaint->user_id !== null, fn ($q) => $q->where('users.id', '!=', $complaint->user_id))
            ->pluck('users.id');

        $push = app(FirebasePushService::class);
        $sent = 0;
        foreach ($supporters as $userId) {
            // Aynı şikayet için ikinci kez haber verilmez (ör. komut iki kez çalışırsa).
            $exists = ComplaintNotification::where('user_id', $userId)
                ->where('complaint_id', $complaint->id)
                ->where('title', 'Desteklediğiniz şikayet çözüldü')
                ->exists();
            if ($exists) {
                continue;
            }

            $note = filled($complaint->resolution_note) ? ' Belediyenin notu: ' . $complaint->resolution_note : '';
            $notification = ComplaintNotification::create([
                'user_id' => $userId,
                'complaint_id' => $complaint->id,
                'title' => 'Desteklediğiniz şikayet çözüldü',
                'message' => '“' . $complaint->title . '” şikayeti çözüldü.' . $note,
                'status' => $complaint->status,
            ]);
            // Bildirim kaydı kalıcıdır; push gönderilemezse uygulama içinde yine görünür.
            $push->send($notification);
            $sent++;
        }

        return $sent;
    }
}
