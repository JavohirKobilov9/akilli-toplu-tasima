<?php

namespace Database\Seeders;

use App\Models\Complaint;
use App\Models\ComplaintEvent;
use App\Models\Line;
use App\Models\User;
use App\Support\SyntheticNames;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sentetik veriye "yakın tarihli" hareket ekler; sunumdan hemen önce çalıştırılır.
 * Böylece "Son 24 saat / Son 7 gün" filtreleri ve "Çözülenler" sekmesi boş kalmaz.
 *
 * Çalıştırma:  php artisan db:seed --class=RecentActivitySeeder
 *
 * - Son 24 saate 4, son 2-6 güne 6 yeni sentetik şikayet ekler.
 * - 7-28 gün önce yazılmış 8 açık sentetik şikayeti, yazıldıktan 6 saat - 5 gün sonra "Çözüldü" yapar.
 * Yalnızca is_synthetic kayıtlara dokunur, bildirim göndermez.
 */
class RecentActivitySeeder extends Seeder
{
    public function run(): void
    {
        $lines = Line::where('is_active', true)->where('code', 'like', 'BRT%')->get();
        if ($lines->isEmpty()) {
            $this->command?->warn('Aktif BRT hattı yok; işlem yapılmadı.');
            return;
        }
        $moderator = User::where('role', 'admin')->whereNull('disabled_at')->inRandomOrder()->first()
            ?? User::where('role', 'admin')->inRandomOrder()->first();

        $created = 0;
        $resolved = 0;
        DB::transaction(function () use ($lines, $moderator, &$created, &$resolved) {
            $helper = new SyntheticLineComplaintsSeeder();
            $notes = SyntheticLineComplaintsSeeder::NOTES;
            shuffle($notes);

            // [kaç kayıt, en az saat önce, en çok saat önce]
            foreach ([[4, 1, 20], [6, 30, 140]] as [$count, $minHours, $maxHours]) {
                for ($i = 0; $i < $count; $i++) {
                    $line = $lines->random();
                    [$title, $text, $category] = array_pop($notes) ?? SyntheticLineComplaintsSeeder::NOTES[0];
                    $stops = $line->stops()->whereNotNull('latitude')->whereNotNull('longitude')->get();
                    [$latitude, $longitude, $stopId] = $helper->position($stops, $helper->routePoints($line));
                    $when = now()->subMinutes(random_int($minHours * 60, $maxHours * 60));

                    $complaint = new Complaint();
                    $complaint->timestamps = false;
                    $complaint->forceFill([
                        'user_id' => null,
                        'guest_name' => SyntheticNames::fullName(),
                        'is_synthetic' => true,
                        'title' => $title,
                        'description' => $text,
                        'category' => $category,
                        'status' => 'Beklemede',
                        'line_id' => $line->id,
                        'line' => $line->name,
                        'stop_id' => $stopId,
                        'latitude' => $latitude,
                        'longitude' => $longitude,
                        'created_at' => $when,
                        'updated_at' => $when,
                    ])->save();
                    $created++;
                }
            }

            // Hesapsız sentetik kayıtlarda onay adımı yoktur; çözüm doğrudan kapanır.
            $open = Complaint::where('is_synthetic', true)
                ->whereNull('user_id')
                ->whereIn('status', ['Beklemede', 'İnceleniyor'])
                ->whereBetween('created_at', [now()->subDays(28), now()->subDays(7)])
                ->inRandomOrder()
                ->limit(8)
                ->get();

            foreach ($open as $complaint) {
                // Gerçekçi çözüm süresi: birkaç saat ile birkaç gün arası.
                $at = $complaint->created_at->copy()->addMinutes(random_int(6 * 60, 5 * 24 * 60));
                if ($at->greaterThan(now()->subHours(2))) {
                    $at = now()->subHours(2);
                }
                $solution = ModeratorDemoSeeder::SOLUTIONS[array_rand(ModeratorDemoSeeder::SOLUTIONS)];

                if ($moderator) {
                    (new ComplaintEvent())->forceFill([
                        'complaint_id' => $complaint->id, 'actor_id' => $moderator->id, 'type' => 'status_changed',
                        'from_status' => $complaint->status, 'to_status' => 'Çözüldü', 'note' => $solution,
                        'created_at' => $at, 'updated_at' => $at,
                    ])->save();
                }

                $complaint->timestamps = false;
                $complaint->forceFill([
                    'status' => 'Çözüldü',
                    'moderator_reply' => $solution,
                    'resolution_note' => $solution,
                    'resolved_at' => $at,
                    'resolved_by' => $moderator?->id,
                    'moderator_id' => $moderator?->id ?? $complaint->moderator_id,
                    'updated_at' => $at,
                ])->save();
                $resolved++;
            }
        });

        $this->command?->info("Yeni sentetik şikayet: {$created}, çözüldü yapılan: {$resolved}");
    }
}
