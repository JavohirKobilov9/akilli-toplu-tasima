<?php

namespace Database\Seeders;

use App\Models\Complaint;
use App\Models\Line;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Her aktif BRT hattına rastgele sentetik şikayet/öneri ekler (sunum ve deneme verisi).
 *
 * Çalıştırma:  php artisan db:seed --class=SyntheticLineComplaintsSeeder
 * Tekrar çalıştırmak güvenlidir: bu üreticinin verisi bulunan hat atlanır.
 *
 * Bu kayıtlar "is_synthetic = true" ve dolu "guest_name" ile ayırt edilir. Geri almak için:
 *   Complaint::where('is_synthetic', true)->whereNotNull('guest_name')->delete();
 *
 * Bildirim gönderilmez.
 */
class SyntheticLineComplaintsSeeder extends Seeder
{
    private const PER_LINE = [3, 6];

    // Güzergâh ve durak koordinatı olmayan hatlar için Bartın merkezinde yaklaşık alan.
    // Bu hatların pinleri gerçek güzergâhı göstermez.
    private const CENTER = ['lat' => [41.6270, 41.6420], 'lon' => [32.3260, 32.3460]];

    // [başlık, metin, kategori]
    public const NOTES = [
        ['Sabah seferi geç kalıyor', 'Sabah otobüsünü beklerken işe geç kalıyorum.', 'Sefer Gecikmesi'],
        ['Saat çizelgesi için teşekkür', 'Duraktaki yeni saat çizelgesi çok işimize yaradı.', 'Durak Sorunu'],
        ['Bebek arabasıyla binmek zor', 'Bebek arabasıyla binmek biraz daha kolay olabilir.', 'Diğer'],
        ['İş çıkışına ek sefer', 'İş çıkışına bir ek sefer, hepimize iyi gelir.', 'Yoğunluk'],
        ['Durak anonsu isteği', 'Durağın adını araç içinde de duymak isterim.', 'Diğer'],
        ['Temiz araç için teşekkür', 'Bu sabah tertemiz bir araçla geldik. Teşekkürler!', 'Araç Temizliği'],
        ['Akşam seferleri seyrek', 'Akşam saatlerinde iki sefer arası çok uzun sürüyor.', 'Sefer Gecikmesi'],
        ['Otobüs erken geçiyor', 'Otobüs bazen saatinden önce geçiyor, kaçırıyoruz.', 'Sefer Gecikmesi'],
        ['Hafta sonu bekleme süresi', 'Hafta sonu durakta yarım saatten fazla bekledim.', 'Sefer Gecikmesi'],
        ['Araç aşırı kalabalık', 'Ders çıkışında araçta adım atacak yer kalmıyor.', 'Yoğunluk'],
        ['Durağa sığmıyoruz', 'Sabah saatlerinde bir sonraki araca kalanlar oluyor.', 'Yoğunluk'],
        ['Durakta oturma yeri yok', 'Durakta oturacak bir yer olsa yaşlılar için iyi olur.', 'Durak Sorunu'],
        ['Durağa sundurma gerekli', 'Yağmurlu günlerde durakta sığınacak yer bulamıyoruz.', 'Durak Sorunu'],
        ['Durak aydınlatması yetersiz', 'Akşamları durak çok karanlık, aydınlatma gerekiyor.', 'Durak Sorunu'],
        ['Durak tabelası okunmuyor', 'Durak tabelasındaki yazılar silinmiş, okunmuyor.', 'Durak Sorunu'],
        ['Koltuklar kirli', 'Koltuklar uzun süredir silinmemiş gibi görünüyor.', 'Araç Temizliği'],
        ['Araç içinde koku var', 'Araç içi havalandırılsa yolculuk daha rahat olur.', 'Araç Temizliği'],
        ['Camlar çok kirli', 'Camlar o kadar kirli ki ineceğim durağı seçemedim.', 'Araç Temizliği'],
        ['Kapı erken kapandı', 'Ben binerken kapı kapanmaya başladı, biraz daha dikkat edilmeli.', 'Şoför Davranışı'],
        ['Ani frenler', 'Ani frenler yüzünden ayaktaki yolcular zorlanıyor.', 'Şoför Davranışı'],
        ['Durakta durulmadı', 'El kaldırdığım halde araç durakta durmadan geçti.', 'Şoför Davranışı'],
        ['Güler yüzlü sürücü', 'Sürücümüz yaşlı bir yolcuyu sabırla bekledi. Teşekkürler!', 'Şoför Davranışı'],
        ['Güzergah uzatılsa', 'Güzergah yeni konutların önünden de geçse çok iyi olur.', 'Güzergah Sorunu'],
        ['Aktarma saatleri uymuyor', 'Aktarma yapacağım otobüs ben inmeden kalkmış oluyor.', 'Güzergah Sorunu'],
        ['Güzergah değişikliği duyurulmadı', 'Güzergah değişikliğinden haberimiz olmadı, boşuna bekledik.', 'Güzergah Sorunu'],
        ['Klima çalışmıyor', 'Sıcak havada klima çalışmayınca yolculuk çok zor geçiyor.', 'Diğer'],
        ['Kart okuyucu arızalı', 'Kart okuyucu bu hafta iki kez çalışmadı.', 'Diğer'],
        ['Tekerlekli sandalye rampası', 'Tekerlekli sandalye rampası her araçta çalışır durumda olmalı.', 'Diğer'],
    ];

    public function run(): void
    {
        $lines = Line::where('is_active', true)->where('code', 'like', 'BRT%')->orderBy('code')->get();
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($lines, &$created, &$skipped) {
            // Metinler önce hep birlikte kullanılsın diye karışık bir desteden dağıtılır.
            $deck = [];

            foreach ($lines as $line) {
                $exists = Complaint::where('line_id', $line->id)
                    ->where('is_synthetic', true)
                    ->whereNotNull('guest_name')
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $stops = $line->stops()->whereNotNull('latitude')->whereNotNull('longitude')->get();
                $route = $this->routePoints($line);
                $used = [];

                for ($i = random_int(...self::PER_LINE); $i > 0; $i--) {
                    do {
                        if ($deck === []) {
                            $deck = array_keys(self::NOTES);
                            shuffle($deck);
                        }
                        $key = array_pop($deck);
                    } while (isset($used[$key]));
                    $used[$key] = true;

                    [$title, $text, $category] = self::NOTES[$key];
                    [$latitude, $longitude, $stopId] = $this->position($stops, $route);
                    // Son 45 gün içinde, 06:30 - 21:30 arasında rastgele bir an.
                    $when = now()->subDays(random_int(1, 45))->setTime(6, 30)->addMinutes(random_int(0, 900));

                    $complaint = new Complaint();
                    $complaint->timestamps = false;
                    $complaint->forceFill([
                        'user_id' => null,
                        'guest_name' => \App\Support\SyntheticNames::fullName(),
                        'is_synthetic' => true,
                        'title' => $title,
                        'description' => $text,
                        'category' => $category,
                        // Reddedilen/kapanan kayıtlar listede görünmediği için yalnızca açık durumlar.
                        'status' => random_int(1, 100) <= 65 ? 'Beklemede' : 'İnceleniyor',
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
        });

        $this->command?->info("Eklenen sentetik kayıt: {$created}, atlanan hat: {$skipped}, toplam hat: {$lines->count()}");
    }

    public function routePoints(Line $line): array
    {
        $geometry = $line->route_geometry;
        if (is_string($geometry)) {
            $geometry = json_decode($geometry, true);
        }

        return $geometry['coordinates'] ?? [];
    }

    // [enlem, boylam, durak id]. Öncelik: durak, sonra güzergâh, en son merkez.
    public function position($stops, array $route): array
    {
        // Üst üste binen pinler seçilebilsin diye birkaç metrelik sapma.
        $jitter = fn () => random_int(-25, 25) / 100000;

        if ($stops->isNotEmpty()) {
            $stop = $stops->random();

            return [$stop->latitude + $jitter(), $stop->longitude + $jitter(), $stop->id];
        }

        if ($route !== []) {
            // GeoJSON: [boylam, enlem]
            [$longitude, $latitude] = $route[array_rand($route)];

            return [$latitude + $jitter(), $longitude + $jitter(), null];
        }

        $between = fn (array $range) => random_int((int) round($range[0] * 100000), (int) round($range[1] * 100000)) / 100000;

        return [$between(self::CENTER['lat']), $between(self::CENTER['lon']), null];
    }
}
