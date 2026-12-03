<?php

namespace Database\Seeders;

use App\Models\CommentReaction;
use App\Models\Complaint;
use App\Models\ComplaintComment;
use App\Models\ComplaintEvent;
use App\Models\ComplaintMessage;
use App\Models\ComplaintNote;
use App\Models\Line;
use App\Models\ModeratorRating;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Moderatör ekranları için birbiriyle tutarlı örnek veri: hesaplı sentetik kullanıcılar,
 * şikayetleri, mesajlaşmalar, resmi yanıtlar, çözüm süreci, geçmiş, dahili notlar,
 * yorumlar, beğeniler ve moderatör puanları.
 *
 * Çalıştırma:  php artisan db:seed --class=ModeratorDemoSeeder
 * Geri alma:   php artisan db:seed --class=RemoveModeratorDemoSeeder
 *
 * - Sentetik kullanıcılar "ad.soyad.sNN@example.test" adresiyle ayırt edilir. Şifreleri rastgele
 *   üretilir ve hiçbir yere yazılmaz; bu hesaplarla giriş yapılmaz.
 * - Yanıtlar, notlar ve puanlar mevcut moderatör hesabının adına görünür (hesabın kendisi değişmez).
 * - Kayıtlar doğrudan eklenir; e-posta ya da telefon bildirimi gönderilmez.
 */
class ModeratorDemoSeeder extends Seeder
{
    // example.test ayrılmış bir alan adıdır; gerçek bir kişinin adresine denk gelmez.
    public const EMAIL_PATTERN = '%.s__@example.test';

    private const USER_COUNT = 24;

    private const ASK = [
        'Merhaba, şikayetim hakkında bir gelişme var mı?',
        'Bu sorun neredeyse her gün tekrar ediyor, ne zaman çözülür?',
        'İyi günler, incelemeye alındı mı?',
        'Bu sabah aynı sorunu yine yaşadım.',
        'Bilgi verebilir misiniz?',
        'merhaba bir dönüş alabilir miyim',
        'Dün akşam da aynısı oldu, bilginize.',
        'Selamlar, şikayetimi gördünüz mü acaba?',
        'Bu konuda bir şey yapılacak mı? Her gün mağdur oluyoruz.',
    ];

    private const ANSWER = [
        'Merhaba, şikayetinizi aldık ve ilgili birime ilettik.',
        'İyi günler, hat sorumlusuyla görüşüyoruz. Gelişmeyi buradan bildireceğiz.',
        'Bildiriminiz için teşekkürler. Konuyu inceliyoruz.',
        'Yaşadığınız aksaklık için üzgünüz, saatleri kontrol ediyoruz.',
        'Merhaba, konuyu işletme birimimize aktardık. Sonucu size yazacağım.',
        'Bilgi için teşekkür ederiz, araç takip kayıtlarına bakıyoruz.',
        'İyi günler, sahadaki ekibimiz konuyu kontrol edecek.',
    ];

    private const THANKS = [
        'Teşekkür ederim.', 'Anladım, bilgilendirme için sağ olun.', 'Tamam, takip edeceğim.',
        'tamam teşekkürler', 'Peki, bekliyorum.', 'Sağ olun, umarım düzelir.',
    ];

    private const OFFICIAL = [
        'Şikayetiniz incelemeye alınmıştır; hat sorumlusu bilgilendirildi.',
        'Sefer kayıtları kontrol ediliyor, sonuç buradan paylaşılacaktır.',
    ];

    public const SOLUTIONS = [
        'Sefer saatleri yeniden düzenlendi.',
        'İlgili araç temizlendi ve kontrol çizelgesi güncellendi.',
        'Sürücüyle görüşüldü ve gerekli uyarı yapıldı.',
        'Yoğun saatlere ek sefer konuldu.',
        'Durak için bakım ekibi yönlendirildi.',
    ];

    private const REJECTIONS = [
        'Aynı konuda daha önce kayıt açılmış; işlem o kayıt üzerinden yürütülüyor.',
        'Belirtilen saatte bu hatta planlı sefer bulunmuyor.',
        'Konu toplu taşıma hizmetinin kapsamı dışında kalıyor.',
    ];

    private const NOTES = [
        'Hat sorumlusuyla telefonda görüşülecek.',
        'Aynı hatta benzer şikayet var, birlikte değerlendirilsin.',
        'Sürücü vardiya listesi istendi.',
        'Sahada kontrol için ekip bilgilendirildi.',
    ];

    private const COMMENTS = [
        'Ben de aynı sorunu yaşadım.',
        'Bu hatta sabahları gerçekten zor oluyor.',
        'Umarım kısa sürede çözülür.',
        'Katılıyorum, takipteyiz.',
    ];

    // Puan yorumları. Gerçek değerlendirmelerde olduğu gibi çoğu kişi yorum yazmaz.
    private const RATING_COMMENTS = [
        5 => [
            'Çok hızlı dönüş yaptılar, teşekkür ederim.', 'İlgilendiğiniz için teşekkürler, sorun çözüldü.',
            'Gayet nazik ve açıklayıcıydı.', 'Beklediğimden çok daha hızlı halloldu.',
            'teşekkürler ilginiz için sağolun', 'Her adımda bilgi verdiler, memnun kaldım.',
            'Sorunum ertesi gün çözülmüştü, eline sağlık.',
        ],
        4 => [
            'Yardımcı oldular, sadece biraz geç döndüler.', 'Sorun çözüldü ama sefer saatleri hâlâ biraz kayıyor.',
            'Açıklayıcı bir yanıt aldım.', 'İyiydi, teşekkürler.', 'genel olarak memnunum',
            'Kibar bir dönüş oldu, sonucu bekliyorum.',
        ],
        3 => [
            'Yanıt geldi ama sorunun tam çözüldüğünü söyleyemem.', 'Dönüş biraz geç oldu.',
            'Ortalama bir ilgi, daha net bilgi bekliyordum.', 'idare eder',
        ],
        2 => [
            'Hazır cevap gibi bir yanıt aldım.', 'Sorunum hâlâ devam ediyor.',
            'Çok geç döndüler, o arada sorun tekrarladı.', 'Ret gerekçesi bana yeterli gelmedi.',
        ],
        1 => [
            'Hiçbir şey değişmedi, aynı sorunu her gün yaşıyorum.', 'Şikayetim ciddiye alınmadı.',
            'iki gün sonra cevap geldi o da işe yaramadı',
        ],
    ];

    // [senaryo, adet, puan verme olasılığı (%)]. Herkes puan vermez.
    private const SCENARIOS = [
        ['new', 4, 0],
        ['waiting', 6, 0],
        ['active', 10, 45],
        ['pending', 5, 40],
        ['confirmed', 20, 75],
        ['reopened', 5, 70],
        ['rejected', 6, 55],
    ];

    // [başlık, açıklama, kategori]
    private const ISSUES = [
        ['Sabah seferi gecikiyor', 'Sabah otobüsünü beklerken işe geç kalıyorum.', 'Sefer Gecikmesi'],
        ['Akşam seferleri seyrek', 'Akşam saatlerinde iki sefer arası çok uzun sürüyor.', 'Sefer Gecikmesi'],
        ['Araç aşırı kalabalık', 'Ders çıkışında araçta adım atacak yer kalmıyor.', 'Yoğunluk'],
        ['İş çıkışına ek sefer', 'İş çıkışına bir ek sefer, hepimize iyi gelir.', 'Yoğunluk'],
        ['Koltuklar kirli', 'Koltuklar uzun süredir silinmemiş gibi görünüyor.', 'Araç Temizliği'],
        ['Durağa sundurma gerekli', 'Yağmurlu günlerde durakta sığınacak yer bulamıyoruz.', 'Durak Sorunu'],
        ['Durak aydınlatması yetersiz', 'Akşamları durak çok karanlık, aydınlatma gerekiyor.', 'Durak Sorunu'],
        ['Ani frenler', 'Ani frenler yüzünden ayaktaki yolcular zorlanıyor.', 'Şoför Davranışı'],
        ['Durakta durulmadı', 'El kaldırdığım halde araç durakta durmadan geçti.', 'Şoför Davranışı'],
        ['Aktarma saatleri uymuyor', 'Aktarma yapacağım otobüs ben inmeden kalkmış oluyor.', 'Güzergah Sorunu'],
        ['Kart okuyucu arızalı', 'Kart okuyucu bu hafta iki kez çalışmadı.', 'Diğer'],
        ['Klima çalışmıyor', 'Sıcak havada klima çalışmayınca yolculuk çok zor geçiyor.', 'Diğer'],
    ];

    private function pick(array $list)
    {
        return $list[array_rand($list)];
    }

    public function run(): void
    {
        if (User::where('email', 'like', self::EMAIL_PATTERN)->exists()) {
            $this->command?->warn('Moderatör örnek verisi zaten var. Yeniden üretmek için önce RemoveModeratorDemoSeeder çalıştırın.');
            return;
        }

        $moderators = User::where('role', 'admin')->whereNull('disabled_at')->orderBy('id')->get();
        if ($moderators->isEmpty()) {
            $this->command?->error('Aktif moderatör hesabı yok; önce panelden bir moderatör oluşturun.');
            return;
        }
        $lines = Line::where('is_active', true)->where('code', 'like', 'BRT%')->get();

        $total = DB::transaction(function () use ($moderators, $lines) {
            $users = [];
            for ($i = 1; $i <= self::USER_COUNT; $i++) {
                $name = \App\Support\SyntheticNames::fullName();
                $user = new User();
                $user->forceFill([
                    'name' => $name,
                    'email' => sprintf('%s.s%02d@example.test', \App\Support\SyntheticNames::emailLocal($name), $i),
                    'password' => Hash::make(Str::random(48)),
                    'role' => 'user',
                ])->saveQuietly();
                $users[] = $user;
            }

            $total = 0;
            foreach (self::SCENARIOS as [$scenario, $count, $rateChance]) {
                for ($i = 0; $i < $count; $i++) {
                    $line = $lines->random();
                    // Hattın sorumlusu varsa o, yoksa moderatörlerden biri ilgilenir.
                    $moderator = $moderators->firstWhere('id', $line->responsible_user_id) ?? $moderators->random();
                    $this->conversation($scenario, $users[$total % count($users)], $moderator, $line, $rateChance);
                    $total++;
                }
            }

            $this->comments($users);

            return $total;
        });

        $this->command?->info('Eklenen: ' . self::USER_COUNT . " sentetik kullanıcı, {$total} şikayet.");
    }

    private function conversation(string $scenario, User $user, User $moderator, Line $line, int $rateChance): void
    {
        [$title, $description, $category] = $this->pick(self::ISSUES);

        // Zaman ileri doğru akar; onay bekleyen çözümler 7 günlük süre dolmasın diye yenidir.
        $created = match ($scenario) {
            'new', 'waiting' => now()->subHours(random_int(20, 90)),
            'pending' => now()->subDays(random_int(4, 6)),
            default => now()->subDays(random_int(8, 90)),
        };
        $clock = $created->copy();
        $next = function (int $minHours, int $maxHours) use (&$clock): Carbon {
            $clock = $clock->copy()->addMinutes(random_int($minHours * 60, $maxHours * 60));
            return $clock;
        };

        // Yakındaki bir şikayetin konumu kullanılır (aynı hattın pinleriyle uyumlu olsun).
        $near = Complaint::where('line_id', $line->id)->whereNotNull('latitude')->inRandomOrder()->first();

        $complaint = new Complaint();
        $complaint->timestamps = false;
        $complaint->forceFill([
            'user_id' => $user->id,
            'is_synthetic' => true,
            'title' => $title,
            'description' => $description,
            'category' => $category,
            'status' => 'Beklemede',
            'line_id' => $line->id,
            'latitude' => $near?->latitude,
            'longitude' => $near?->longitude,
            'created_at' => $created,
            'updated_at' => $created,
        ])->save();
        $this->event($complaint, $user, 'created', null, 'Beklemede', null, $created);

        if ($scenario === 'new') {
            return;
        }

        $this->message($complaint, $user, 'user', $this->pick(self::ASK), $next(1, 6), $scenario !== 'waiting');
        if ($scenario === 'waiting') {
            return;
        }

        // İlk yanıt çoğunlukla birkaç saat içinde, bazen bir iki gün sonra gelir.
        $roll = random_int(1, 100);
        $replyHours = $roll <= 60 ? [1, 4] : ($roll <= 85 ? [4, 12] : [18, 48]);
        $answeredAt = $next(...$replyHours);
        $slow = $replyHours[0] >= 18;
        $this->event($complaint, $moderator, 'status_changed', 'Beklemede', 'İnceleniyor', null, $answeredAt);
        $this->message($complaint, $moderator, 'staff', $this->pick(self::ANSWER), $answeredAt, true);
        $this->note($complaint, $moderator, $this->pick(self::NOTES), $next(0, 3));
        $this->message($complaint, $user, 'user', $this->pick(self::THANKS), $next(1, 5), true);

        $changes = ['status' => 'İnceleniyor', 'moderator_id' => $moderator->id];

        if ($scenario === 'active') {
            $reply = $this->pick(self::OFFICIAL);
            $this->event($complaint, $moderator, 'moderator_reply', 'İnceleniyor', 'İnceleniyor', $reply, $next(2, 12));
            $changes['moderator_reply'] = $reply;
        } elseif ($scenario === 'rejected') {
            $reason = $this->pick(self::REJECTIONS);
            $this->event($complaint, $moderator, 'status_changed', 'İnceleniyor', 'Reddedildi', $reason, $next(4, 24));
            $changes['status'] = 'Reddedildi';
            $changes['moderator_reply'] = $reason;
        } else {
            $solution = $this->pick(self::SOLUTIONS);
            $resolvedAt = $next(6, $scenario === 'pending' ? 24 : 72);
            $this->event($complaint, $moderator, 'status_changed', 'İnceleniyor', 'Çözüldü', $solution, $resolvedAt);
            $changes['moderator_reply'] = $solution;
            if ($scenario === 'reopened') {
                $why = 'Sorun aynı şekilde devam ediyor.';
                $this->event($complaint, $user, 'resolution_rejected', 'Çözüldü', 'İnceleniyor', $why, $next(5, 30));
            } else {
                $changes = array_merge($changes, [
                    'status' => 'Çözüldü',
                    'resolution_note' => $solution,
                    'resolution_state' => $scenario === 'confirmed' ? 'confirmed' : 'pending',
                    'resolved_at' => $resolvedAt,
                    'resolved_by' => $moderator->id,
                ]);
                if ($scenario === 'confirmed') {
                    $this->event($complaint, $user, 'resolution_confirmed', 'Çözüldü', 'Çözüldü', null, $next(3, 30));
                }
            }
        }

        $complaint->forceFill($changes + ['updated_at' => $clock])->save();

        $score = random_int(1, 100) <= $rateChance ? $this->score($scenario, $slow) : null;
        if ($score !== null) {
            $ratedAt = $next(1, 4);
            (new ModeratorRating())->forceFill([
                'complaint_id' => $complaint->id,
                'user_id' => $user->id,
                'moderator_id' => $moderator->id,
                'score' => $score,
                'comment' => random_int(1, 100) <= 60 ? $this->pick(self::RATING_COMMENTS[$score]) : null,
                'created_at' => $ratedAt,
                'updated_at' => $ratedAt,
            ])->save();
        }
    }

    // Puan, şikayetin sonucuna ve yanıt hızına göre değişir.
    private function score(string $scenario, bool $slow): int
    {
        $pool = match ($scenario) {
            'confirmed' => $slow ? [5, 4, 4, 3] : [5, 5, 5, 5, 4, 4],
            'pending' => [5, 4, 4, 3],
            'active' => $slow ? [3, 2, 3, 4] : [5, 4, 4, 3],
            'reopened' => [3, 2, 2, 1],
            default => [4, 3, 2, 2, 1],
        };

        return $pool[array_rand($pool)];
    }

    // Hiçbir kayıt gelecekte görünmesin.
    private function past(Carbon $at): Carbon
    {
        return $at->isFuture() ? now()->subMinutes(random_int(1, 30)) : $at;
    }

    private function message(Complaint $complaint, User $sender, string $role, string $body, Carbon $at, bool $read): void
    {
        $at = $this->past($at);
        (new ComplaintMessage())->forceFill([
            'complaint_id' => $complaint->id, 'sender_id' => $sender->id, 'sender_role' => $role,
            'body' => $body, 'read_at' => $read ? $at : null, 'created_at' => $at, 'updated_at' => $at,
        ])->save();
    }

    private function event(Complaint $complaint, User $actor, string $type, ?string $from, string $to, ?string $note, Carbon $at): void
    {
        $at = $this->past($at);
        (new ComplaintEvent())->forceFill([
            'complaint_id' => $complaint->id, 'actor_id' => $actor->id, 'type' => $type,
            'from_status' => $from, 'to_status' => $to, 'note' => $note, 'created_at' => $at, 'updated_at' => $at,
        ])->save();
    }

    private function note(Complaint $complaint, User $author, string $body, Carbon $at): void
    {
        $at = $this->past($at);
        (new ComplaintNote())->forceFill([
            'complaint_id' => $complaint->id, 'author_id' => $author->id, 'body' => $body,
            'created_at' => $at, 'updated_at' => $at,
        ])->save();
    }

    // Yorum ve beğeniler yalnızca sentetik şikayetlere yazılır.
    private function comments(array $users): void
    {
        $targets = Complaint::publiclyListed()->where('is_synthetic', true)->inRandomOrder()->limit(25)->get();

        foreach ($targets as $complaint) {
            foreach (collect($users)->shuffle()->take(random_int(1, 3)) as $author) {
                $comment = ComplaintComment::create([
                    'complaint_id' => $complaint->id,
                    'user_id' => $author->id,
                    'comment' => $this->pick(self::COMMENTS),
                ]);
                foreach (collect($users)->shuffle()->take(random_int(0, 5)) as $voter) {
                    CommentReaction::create([
                        'comment_id' => $comment->id,
                        'user_id' => $voter->id,
                        'reaction' => random_int(1, 10) <= 8 ? 'like' : 'dislike',
                    ]);
                }
            }
        }
    }

    // Sentetik kullanıcıları ve onlara ait her şeyi siler.
    public static function remove(): int
    {
        $users = User::where('email', 'like', self::EMAIL_PATTERN)->get();
        foreach ($users as $user) {
            app(AccountDeletionService::class)->delete($user);
        }

        return $users->count();
    }
}
