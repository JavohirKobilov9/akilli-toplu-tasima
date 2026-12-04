<?php

namespace App\Console\Commands;

use App\Models\Complaint;
use App\Models\ComplaintEvent;
use Illuminate\Console\Command;

/**
 * Çözüldü olarak bildirilip kullanıcının onayını bekleyen şikayetler, belirli bir süre
 * yanıt gelmezse kendiliğinden kapanır (varsayılan 7 gün).
 */
class AutoCloseResolvedComplaints extends Command
{
    protected $signature = 'complaints:auto-close-resolved {--days=7 : Onay için beklenecek gün sayısı}';

    protected $description = 'Kullanıcı yanıt vermeyen çözüm onaylarını süre dolunca kapatır.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $closed = 0;

        Complaint::where('status', 'Çözüldü')
            ->where('resolution_state', 'pending')
            ->where('resolved_at', '<=', now()->subDays($days))
            ->each(function (Complaint $complaint) use (&$closed) {
                $complaint->forceFill(['resolution_state' => 'auto_closed'])->save();
                ComplaintEvent::create([
                    'complaint_id' => $complaint->id,
                    'actor_id' => null,
                    'type' => 'resolution_auto_closed',
                    'from_status' => 'Çözüldü',
                    'to_status' => 'Çözüldü',
                ]);
                // Çözüm kesinleşti: şikayeti destekleyenlere de haber verilir.
                \App\Support\SupporterNotifier::resolved($complaint);
                $closed++;
            });

        $this->info("{$closed} şikayet kapatıldı.");

        return self::SUCCESS;
    }
}
