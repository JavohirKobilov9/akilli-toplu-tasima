<?php

namespace App\Support;

use App\Models\AssistantAnswer;
use App\Models\Complaint;
use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Akıllı Taşıt Asistanı: kural tabanlı, kendi verimizle cevap verir (yapay zekâ ya da dış servis yok).
 * Soruyu sadeleştirip (küçük harf, aksansız) anahtar sözcüklerle niyeti bulur; hat kodu ve durak adını tanır.
 * Bilmediği bir şeyi uydurmaz: veri yoksa bunu söyler ve belediye iletişim bilgisini verir.
 */
class Assistant
{
    private const DAYS = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'];

    // Durak adlarında tek başına anlam taşımayan sözcükler (eşleşmede sayılmaz).
    private const GENERIC = ['onu', 'alti', 'ustu', 'kavsagi', 'kavsak', 'mahallesi', 'mahalle', 'durak', 'duragi', 'mudurlugu',
        'komutanligi', 'merkez', 'yeni', 'eski', 'isikli', 'geciti', 'gecit', 'karsisi', 'okulu', 'sitesi', 'mevkii'];

    /**
     * @param  array{line?: string}  $context  Önceki cevaptan dönen bağlam ("peki yarın?" gibi devam soruları için).
     * @param  User|null  $user  Giriş yapmış kullanıcı; kişiye özel sorular için.
     */
    public static function reply(string $message, array $context = [], ?User $user = null): array
    {
        $out = self::route($message, self::norm($message), $context, $user);
        $line = $out['_line'] ?? (is_string($context['line'] ?? null) ? $context['line'] : null);
        unset($out['_line']);
        $out['context'] = $line ? ['line' => $line] : null;

        return $out;
    }

    private static function route(string $message, string $t, array $context, ?User $user): array
    {
        if ($t === '') {
            return self::help();
        }
        if (self::any($t, ['acil', '112', 'yarala', 'ambulans'])) {
            return self::answer(
                'Can güvenliğini tehdit eden bir durum varsa şikayet yazmayın, hemen '.config('kurum.acil').'’yi arayın.',
                ['Şikayet nasıl yapılır?', 'İletişim bilgileri']
            );
        }
        // İnsanla görüşmek isteyene yetkiliye iletme seçeneği sunulur.
        if (self::any($t, ['yetkili', 'moderator', 'gorevli', 'temsilci', 'canli destek', 'insanla', 'biriyle gorus', 'biriyle konus', 'operator'])) {
            return self::handoff();
        }
        // Belediyenin panelden yazdığı cevaplar (anahtar sözcük geçerse).
        if ($custom = self::customAnswer($t)) {
            return $custom;
        }
        if (self::any($t, ['iletisim', 'telefon', 'adres', 'eposta', 'e posta', 'mail', 'ulas', 'belediye'])) {
            return self::contact();
        }
        if (self::any($t, ['sifre', 'parola', 'giris yap', 'kayit ol', 'uye ol', 'hesap'])) {
            return self::answer(
                "Şifrenizi unuttuysanız giriş ekranında “Şifremi unuttum”u seçin; e-postanıza ya da telefonunuza bir kod gönderilir.\n"
                ."Üye değilseniz “Kayıt ol” ile hesap açabilirsiniz. Güvenlik için 3 kez yanlış şifre girerseniz şifrenizi sıfırlamanız gerekir.",
                ['Şikayet nasıl yapılır?'],
                self::link('Giriş yap', '/sikayetler', 'login')
            );
        }
        if (self::any($t, ['puan', 'yildiz', 'degerlendir'])) {
            return self::answer(
                'Şikayetiniz çözülüp kapandığında çözümü 1–5 yıldızla puanlayabilirsiniz. Yorum yazmanız isteğe bağlıdır; '
                .'diğer kullanıcılar yalnızca yıldızı görür, yorumunuz gösterilmez.',
                ['Şikayetim ne zaman cevaplanır?']
            );
        }
        if (self::any($t, ['ben de yasiyorum', 'destek'])) {
            return self::answer(
                'Başkasının açtığı açık bir şikayette “Ben de yaşıyorum” düğmesine basarak destek verebilirsiniz. '
                .'Çok destek alan şikayetler öncelikli işaretlenir; çözülünce destek verenlere de bildirim gelir.',
                ['Şikayet nasıl yapılır?']
            );
        }
        if (self::any($t, ['beklemede', 'inceleniyor', 'reddedildi', 'ne demek'])) {
            return self::answer(
                "Şikayet durumları:\n• Beklemede: henüz incelenmedi.\n• İnceleniyor: ilgili birim konuyu ele aldı.\n"
                ."• Çözüldü: çözüm bildirildi; sizden onay istenir.\n• Reddedildi: gerekçesiyle birlikte reddedildi (örneğin aynı konuda daha önce kayıt açılmışsa).",
                ['Şikayetim ne zaman cevaplanır?']
            );
        }
        // Kişiye özel: "şikayetlerim ne durumda?", "kaç şikayetim çözüldü?"
        if (self::any($t, ['sikayetlerim', 'sikayetimin', 'sikayetim ne durum', 'sikayetim durum', 'kac sikayetim'])) {
            return self::myComplaints($user);
        }
        // Genel rakamlar: "bu ay kaç şikayet çözüldü?", "ortalama çözüm süresi".
        if (self::any($t, ['istatistik', 'ortalama', 'cozum suresi', 'ne kadar surede']) || (self::any($t, ['sikayet']) && self::any($t, ['bu ay', 'bu hafta', 'toplam', 'kac']))) {
            return self::stats($t);
        }
        // Sorun anlatıyorsa kategori önerilir ve şikayet formu hazır açılır.
        if ($draft = self::draftFrom($message, $t)) {
            return $draft;
        }
        if (self::any($t, ['sikayet']) && self::any($t, ['durum', 'takip', 'ne zaman', 'cevap', 'sonuc', 'yanit', 'cozul', 'ilerle', 'bekl'])) {
            return self::answer(
                "Şikayetinizin durumunu “Şikayetlerim” bölümünden görebilirsiniz: Beklemede → İnceleniyor → Çözüldü ya da Reddedildi. "
                ."Durum değiştikçe bildirim alırsınız, ilgili moderatörle mesajlaşabilirsiniz.\n"
                .'Çözüm bildirilirse sizden onay istenir; 7 gün yanıt vermezseniz şikayet kendiliğinden kapanır.',
                ['Şikayet durumları ne demek?', 'İletişim bilgileri'],
                self::link('Şikayetlerim', '/sikayetler', 'mine')
            );
        }
        if (self::any($t, ['sikayet', 'bildir', 'oneri'])) {
            return self::answer(
                "Şikayet ya da öneri göndermek için:\n1. Giriş yapın ya da kayıt olun.\n2. “Şikayet oluştur” bölümünden hattı, durağı ve kategoriyi seçin.\n"
                ."3. Sorunu kısaca yazın; isterseniz fotoğraf ya da video ekleyip konumu işaretleyin.\n4. Gönderin; durumunu “Şikayetlerim” bölümünden takip edin.",
                ['Şikayetim ne zaman cevaplanır?', 'Şikayet durumları ne demek?'],
                self::link('Şikayet oluştur', '/sikayetler?yeni=1', 'create')
            );
        }

        $line = self::findLine($t);
        // Devam sorusu: "peki yarın?", "dönüş seferleri?" → önceki konuşmadaki hat.
        if (!$line && ($context['line'] ?? null) && self::any($t, ['peki', 'yarin', 'bugun', 'donus', 'gidis', 'ilk', 'son', 'hafta', 'pazar', 'cumartesi', 'pazartesi', 'sali', 'carsamba', 'persembe', 'cuma'])) {
            $line = Line::where('is_active', true)->where('code', $context['line'])->first();
            if ($line) {
                return self::departures($line, $t);
            }
        }
        if ($line) {
            return self::any($t, ['sefer', 'saat', 'kalk', 'kacta', 'ne zaman', 'sonraki', 'otobus', 'yarin', 'donus', 'gidis', 'ilk', 'son'])
                ? self::departures($line, $t)
                : self::lineInfo($line);
        }
        if (self::any($t, ['hangi hat', 'hatlar', 'hat listesi', 'kac hat'])) {
            return self::lineList();
        }
        if ($stop = self::findStop($t)) {
            return self::stopLines($stop);
        }
        if (self::any($t, ['sefer', 'saat', 'kalkis', 'kacta'])) {
            return self::answer(
                'Hangi hattın seferlerini öğrenmek istiyorsunuz? Hat kodunu yazın, örneğin “'.self::sampleLine().' ne zaman kalkıyor?”.',
                [self::sampleLine().' ne zaman kalkıyor?', 'Hangi hatlar var?']
            );
        }
        if (self::any($t, ['merhaba', 'selam', 'gunaydin', 'iyi gunler', 'iyi aksam', 'yardim', 'neler', 'ne yapabil'])) {
            return self::help();
        }

        return self::answer(
            'Bunu tam anlayamadım. Hat kodu (örneğin '.self::sampleLine().'), durak adı ya da şikayet süreciyle ilgili sorabilirsiniz. '
            .'Cevap bulamazsanız '.config('kurum.ad').'’ni '.config('kurum.telefon').' numarasından arayabilirsiniz.',
            self::suggestions()
        ) + ['_miss' => true];
    }

    // ---- Cevaplar ----

    public static function help(): array
    {
        return self::answer(
            'Merhaba! Ben Akıllı Taşıt Asistanı. Şikayet süreci, hat güzergâhları, sefer saatleri ve iletişim bilgileri konusunda yardımcı olabilirim.',
            self::suggestions()
        );
    }

    private static function contact(): array
    {
        return self::answer(
            config('kurum.ad')."\nAdres: ".config('kurum.adres')."\nTelefon: ".config('kurum.telefon')
            ."\nE-posta: ".config('kurum.eposta')."\nWeb: ".config('kurum.web'),
            ['Şikayet nasıl yapılır?'],
            self::link('Web sitesi', config('kurum.web'), 'url')
        );
    }

    private static function lineList(): array
    {
        $lines = Line::where('is_active', true)->orderBy('code')->get(['code', 'name']);
        if ($lines->isEmpty()) {
            return self::answer('Şu an listelenecek aktif hat bulunmuyor.', self::suggestions());
        }
        $text = 'Aktif '.$lines->count()." hat var:\n".$lines->map(fn ($l) => "• {$l->code} · {$l->name}")->implode("\n");

        return self::answer($text."\n\nBir hattın kodunu yazarak güzergâhını ve sefer saatlerini sorabilirsiniz.", [self::sampleLine().' ne zaman kalkıyor?']);
    }

    private static function lineInfo(Line $line): array
    {
        $stops = $line->stops()->where('stops.is_active', true)->pluck('stops.name');
        $text = "{$line->code} · {$line->name}";
        $text .= $stops->isEmpty()
            ? "\nBu hattın durak sırası sistemde henüz yer almıyor; güzergâh adı yukarıdaki gibidir."
            : "\nDurak sırası: ".$stops->implode(' → ');

        return self::answer($text, ["{$line->code} ne zaman kalkıyor?", 'Şikayet nasıl yapılır?']) + ['_line' => $line->code];
    }

    private static function stopLines(Stop $stop): array
    {
        $lines = $stop->lines()->where('lines.is_active', true)->orderBy('lines.code')->get(['lines.code', 'lines.name']);
        $text = $lines->isEmpty()
            ? "{$stop->name} durağı sistemde kayıtlı, ancak bu durak için hat bilgisi henüz girilmemiş."
            : "{$stop->name} durağından geçen hatlar:\n".$lines->map(fn ($l) => "• {$l->code} · {$l->name}")->implode("\n");

        return self::answer($text, ['Hangi hatlar var?', 'Şikayet nasıl yapılır?']);
    }

    // Sefer saatleri. Soruda gün ("yarın", "pazar"), yön ("dönüş") ve "ilk/son sefer" varsa ona göre cevaplanır.
    private static function departures(Line $line, string $t = ''): array
    {
        $now = now('Europe/Istanbul');
        $rows = DB::table('line_schedules')->where('line_id', $line->id)->get(['service_period', 'direction', 'departure_time']);
        $wantDirection = self::any($t, ['donus']) ? 'Dönüş' : (self::any($t, ['gidis']) ? 'Gidiş' : null);
        $day = self::parseDay($t, $now);
        $isToday = $day->isSameDay($now);

        $listFor = function (Carbon $date) use ($rows, $wantDirection) {
            $out = [];
            foreach ($rows as $r) {
                $direction = $r->direction ?: 'Tek yön';
                if ($wantDirection && $direction !== $wantDirection) {
                    continue;
                }
                if (self::appliesOn((string) $r->service_period, $date->dayOfWeekIso)) {
                    $out[$direction][] = substr((string) $r->departure_time, 0, 5);
                }
            }
            foreach ($out as $d => $times) {
                $out[$d] = array_values(array_unique($times));
                sort($out[$d]);
            }

            return $out;
        };
        $dayName = $day->copy()->locale('tr')->dayName;
        $head = "{$line->code} · {$line->name}";
        $follow = ["{$line->code} yarın ilk sefer ne zaman?", "{$line->code} dönüş seferleri", "{$line->code} hangi duraklardan geçiyor?"];
        $note = "\nSaatler hat çizelgesindeki kalkış saatleridir.";
        $times = $listFor($day);

        if (self::any($t, ['ilk', 'son']) && $times) {
            $first = self::any($t, ['ilk']);
            $parts = [];
            foreach ($times as $direction => $list) {
                $parts[] = "{$direction}: ".($first ? $list[0] : end($list));
            }

            return self::answer("{$head}\n".($isToday ? 'Bugün' : $dayName).' '.($first ? 'ilk' : 'son')." sefer:\n".implode("\n", $parts).$note, $follow) + ['_line' => $line->code];
        }
        if (!$isToday) {
            if (!$times) {
                return self::answer("{$head}\n{$dayName} günü için sefer saati bilgisi bulunamadı.", $follow) + ['_line' => $line->code];
            }
            $parts = [];
            foreach ($times as $direction => $list) {
                $parts[] = "{$direction}: ".implode(', ', array_slice($list, 0, 8)).(count($list) > 8 ? ' … (toplam '.count($list).')' : '');
            }

            return self::answer("{$head}\n{$dayName} seferleri:\n".implode("\n", $parts).$note, $follow) + ['_line' => $line->code];
        }

        $clock = $now->format('H:i');
        $lines = [];
        foreach ($times as $direction => $list) {
            $next = array_slice(array_values(array_filter($list, fn ($x) => $x > $clock)), 0, 4);
            if ($next) {
                $lines[] = "{$direction}: ".implode(', ', $next);
            }
        }
        if ($lines) {
            $text = "{$head}\nBugün ({$clock} itibarıyla) sonraki seferler:\n".implode("\n", $lines);
        } else {
            $tomorrow = $now->copy()->addDay();
            $first = [];
            foreach ($listFor($tomorrow) as $direction => $list) {
                $first[] = "{$direction}: {$list[0]}";
            }
            $text = $head."\nBugün için kalan sefer görünmüyor.".($first
                ? "\nYarın ({$tomorrow->copy()->locale('tr')->dayName}) ilk seferler:\n".implode("\n", $first)
                : "\nBu hat için sefer saati bilgisi bulunamadı.");
        }

        return self::answer($text.$note, $follow) + ['_line' => $line->code];
    }

    // "yarın", "pazar", "hafta sonu" gibi ifadelerden tarih; yoksa bugün.
    private static function parseDay(string $t, Carbon $now): Carbon
    {
        if (self::any($t, ['yarin'])) {
            return $now->copy()->addDay();
        }
        $names = ['pazartesi' => 1, 'sali' => 2, 'carsamba' => 3, 'persembe' => 4, 'cuma' => 5, 'cumartesi' => 6, 'pazar' => 7];
        foreach (explode(' ', $t) as $w) {
            foreach ($names as $name => $iso) {
                if ($w === $name || ($name === 'cuma' && $w === 'cumaya')) {
                    return $now->copy()->addDays(($iso - $now->dayOfWeekIso + 7) % 7);
                }
            }
        }
        if (self::any($t, ['hafta sonu'])) {
            return $now->copy()->addDays((6 - $now->dayOfWeekIso + 7) % 7);
        }
        if (self::any($t, ['hafta ici'])) {
            return $now->dayOfWeekIso <= 5 ? $now->copy() : $now->copy()->addDays(8 - $now->dayOfWeekIso);
        }

        return $now->copy();
    }

    // "Yetkili ile iletişime geç": sohbet, giriş yapmış kullanıcı için bir talebe dönüşür (bkz. AssistantController::handoff).
    public static function handoff(): array
    {
        return self::answer(
            "Sizi belediye yetkilisiyle buluşturabilirim. Aşağıdaki butonla talebinizi iletirseniz yetkili müsait olduğunda size dönüş yapar.\n"
            .'Beklemeniz yeterli: yanıt gelince bildirim alırsınız ve “Mesajlarım” bölümünden okursunuz. Talep için giriş yapmış olmanız gerekir.',
            ['Şikayet nasıl yapılır?', 'İletişim bilgileri'],
            self::link('Yetkili ile iletişime geç', '/sikayetler', 'handoff')
        );
    }

    /** @return string[] Panelden girilen anahtar sözcükler (sadeleştirilmiş, en az 3 harf). */
    public static function keywordList(string $keywords): array
    {
        $out = [];
        foreach (preg_split('/[,\n;]+/u', $keywords) ?: [] as $k) {
            $k = self::norm($k);
            if (mb_strlen($k) >= 3) {
                $out[$k] = true;
            }
        }

        return array_keys($out);
    }

    private static function customAnswer(string $t): ?array
    {
        foreach (AssistantAnswer::where('is_active', true)->orderBy('id')->get() as $item) {
            foreach (self::keywordList($item->keywords) as $keyword) {
                if (self::any($t, [$keyword])) {
                    return self::answer($item->answer, ['Şikayet nasıl yapılır?', 'İletişim bilgileri']);
                }
            }
        }

        return null;
    }

    // Genel şikayet rakamları (kişi bilgisi içermez). Soruda "bu hafta" geçerse hafta, aksi halde ay.
    private static function stats(string $t): array
    {
        $now = now('Europe/Istanbul');
        $week = self::any($t, ['bu hafta', 'haftalik']);
        $start = $week ? $now->copy()->startOfWeek() : $now->copy()->startOfMonth();
        $label = $week ? 'Bu hafta' : $now->copy()->locale('tr')->monthName.' ayında';
        $since = $start->copy()->utc();

        $received = Complaint::where('is_support_request', false)->where('created_at', '>=', $since)->count();
        $resolved = Complaint::where('is_support_request', false)->where('status', 'Çözüldü')->whereRaw('COALESCE(resolved_at, updated_at) >= ?', [$since])->count();
        $open = Complaint::where('is_support_request', false)->whereIn('status', ['Beklemede', 'İnceleniyor'])->count();
        $topCategory = Complaint::where('is_support_request', false)->where('created_at', '>=', $since)->selectRaw('category, count(*) as c')
            ->groupBy('category')->orderByDesc('c')->first();

        $days = Complaint::where('is_support_request', false)->where('status', 'Çözüldü')->whereNotNull('resolved_at')->where('resolved_at', '>=', now()->subDays(90))
            ->get(['created_at', 'resolved_at'])
            ->map(fn ($c) => max(0, $c->created_at->diffInMinutes($c->resolved_at)) / 1440);
        $fmt = fn (float $n) => number_format($n, 1, ',', '.');

        $text = "{$label} {$received} şikayet alındı, {$resolved} şikayet çözüldü. Şu an {$open} şikayet beklemede ya da inceleniyor.";
        if ($topCategory && $received > 0) {
            $text .= "\nEn çok şikayet edilen konu: {$topCategory->category} ({$topCategory->c}).";
        }
        $text .= $days->count() >= 3
            ? "\nSon 90 günde çözülen şikayetlerde ortalama çözüm süresi {$fmt($days->avg())} gündür."
            : "\nOrtalama çözüm süresini hesaplamak için henüz yeterli çözülmüş şikayet yok.";

        return self::answer($text, ['Şikayet nasıl yapılır?', 'Şikayetim ne zaman cevaplanır?']);
    }

    // Giriş yapmış vatandaşın şikayet özeti.
    private static function myComplaints(?User $user): array
    {
        if (!$user) {
            return self::answer('Şikayetlerinizi görmek için giriş yapmanız gerekir.', ['Şikayet nasıl yapılır?'], self::link('Giriş yap', '/sikayetler', 'login'));
        }
        if ($user->isAdmin()) {
            return self::answer('Bu özellik vatandaş hesapları içindir. Yönetim panelinden şikayetleri görebilirsiniz.', ['İletişim bilgileri']);
        }
        $rows = Complaint::where('user_id', $user->id)->latest()->get(['title', 'status', 'resolution_state', 'created_at']);
        if ($rows->isEmpty()) {
            return self::answer('Henüz bir şikayetiniz yok. İsterseniz sorununuzu buraya yazın, şikayet formunu sizin için hazırlayayım.', ['Şikayet nasıl yapılır?']);
        }
        $count = fn (string $status) => $rows->where('status', $status)->count();
        $waiting = $rows->where('status', 'Çözüldü')->where('resolution_state', 'pending')->count();
        $text = "Toplam {$rows->count()} şikayetiniz var: Beklemede {$count('Beklemede')}, İnceleniyor {$count('İnceleniyor')}, Çözüldü {$count('Çözüldü')}, Reddedildi {$count('Reddedildi')}.";
        if ($waiting > 0) {
            $text .= "\n{$waiting} şikayetinizde çözüm onayınızı bekliyoruz.";
        }
        $text .= "\n\nSon şikayetleriniz:\n".$rows->take(3)->map(fn ($c) => "• {$c->title} — {$c->status}")->implode("\n");

        return self::answer($text, ['Şikayet durumları ne demek?'], self::link('Şikayetlerim', '/sikayetler', 'mine'));
    }

    // Soru değil de sorun anlatılıyorsa: kategori önerisi, benzer açık şikayet sayısı ve hazır form.
    private static function draftFrom(string $message, string $t): ?array
    {
        if (strlen($t) < 14 || count(explode(' ', $t)) < 3 || self::any($t, ['duraklari', 'duraklar', 'guzergahi', 'nereden', 'nereye', 'hatlari', 'hangi', 'ne zaman', 'kacta', 'nasil', 'nerede', 'nedir', 'kalkis', 'kalkiyor', 'sefer saat', 'saat kac', 'kac dakika'])) {
            return null;
        }
        $category = ComplaintInsights::suggestCategory($message)['category'];
        if ($category === null) {
            return null;
        }
        $line = self::findLine($t);
        $query = Complaint::publiclyListed()->whereIn('complaints.status', ['Beklemede', 'İnceleniyor'])
            ->where('complaints.category', $category)->where('complaints.created_at', '>=', now()->subDays(30));
        if ($line) {
            $query->where('complaints.line_id', $line->id);
        }
        $open = $query->count();

        $text = "Anlattığınız konu “{$category}” kategorisine uygun görünüyor.";
        if ($open > 0) {
            $text .= "\nSon 30 günde ".($line ? "{$line->code} hattında" : 'benzer')." {$open} açık şikayet var; aynı sorunu yaşıyorsanız ‘Ben de yaşıyorum’ ile destek verebilirsiniz.";
        }
        if (ComplaintInsights::urgencyReasons($message, '')) {
            $text .= "\nCan güvenliğini tehdit eden bir durum varsa hemen ".config('kurum.acil').'’yi arayın.';
        }
        $text .= "\nŞikayet formunu bu bilgilerle sizin için hazırladım.";
        $draft = ['title' => mb_strimwidth(trim($message), 0, 60, '…'), 'description' => trim($message), 'category' => $category, 'line_code' => $line?->code];

        return self::answer($text, ['Şikayetim ne zaman cevaplanır?'], self::link('Şikayet formunu aç', '/sikayetler?yeni=1', 'create', $draft));
    }

    private static function link(string $label, string $href, string $action, ?array $draft = null): array
    {
        return ['label' => $label, 'href' => $href, 'action' => $action] + ($draft ? ['draft' => $draft] : []);
    }

    // ---- Yardımcılar ----

    private static function answer(string $text, array $suggestions = [], ?array $link = null): array
    {
        $out = ['answer' => $text, 'suggestions' => array_values($suggestions)];
        if ($link) {
            $out['link'] = $link;
        }

        return $out;
    }

    private static function suggestions(): array
    {
        return ['Şikayet nasıl yapılır?', 'Şikayetim ne zaman cevaplanır?', self::sampleLine().' ne zaman kalkıyor?', 'Hangi hatlar var?', 'İletişim bilgileri'];
    }

    // Örnek olarak sefer saati kayıtlı ilk aktif hat gösterilir.
    private static function sampleLine(): string
    {
        return Line::where('is_active', true)->whereIn('id', DB::table('line_schedules')->select('line_id'))->orderBy('code')->value('code') ?? 'BRT01';
    }

    private static function findLine(string $t): ?Line
    {
        if (preg_match('/\bbrt ?0*(\d{1,2})\b/', $t, $m) || preg_match('/\b0*(\d{1,2}) ?(?:numarali |nolu |no lu )?hat/', $t, $m) || preg_match('/\bhat 0*(\d{1,2})\b/', $t, $m)) {
            return Line::where('is_active', true)->where('code', sprintf('BRT%02d', (int) $m[1]))->first();
        }

        return null;
    }

    // Durak adı: soruda geçen sözcüklerden biri, adın anlamlı bir sözcüğüyle başlıyorsa eşleşir ("kemerköprüden" → "Kemerköprü").
    private static function findStop(string $t): ?Stop
    {
        $words = array_filter(explode(' ', $t), fn ($w) => strlen($w) >= 4);
        $best = null;
        $bestScore = 0;
        foreach (Stop::where('is_active', true)->get(['id', 'code', 'name']) as $stop) {
            $score = 0;
            foreach (explode(' ', self::norm($stop->name)) as $part) {
                if (strlen($part) < 4 || in_array($part, self::GENERIC, true)) {
                    continue;
                }
                foreach ($words as $w) {
                    if (str_starts_with($w, $part) || (strlen($part) >= 6 && strlen($w) >= 5 && levenshtein(substr($w, 0, strlen($part)), $part) <= 1)) {
                        $score++;
                        break;
                    }
                }
            }
            if ($score > $bestScore) {
                $best = $stop;
                $bestScore = $score;
            }
        }

        return $best;
    }

    // Çizelge adının ("Hafta İçi", "Cumartesi", "Salı - Cuma" …) verilen gün için geçerli olup olmadığı.
    // Bayram, ring ve özel hizmet çizelgeleri günlük sorgulara katılmaz.
    public static function appliesOn(string $period, int $isoDay): bool
    {
        $t = self::norm($period);
        if (preg_match('/bayram|ring|basarkon|ozel/', $t)) {
            return false;
        }
        $days = [];
        if (str_contains($t, 'hafta ici')) {
            $days = [1, 2, 3, 4, 5];
        }
        if (str_contains($t, 'hafta sonu')) {
            $days = array_merge($days, [6, 7]);
        }
        $names = ['pazartesi' => 1, 'sali' => 2, 'carsamba' => 3, 'persembe' => 4, 'cuma' => 5, 'cumartesi' => 6, 'pazar' => 7];
        foreach (explode(' ', $t) as $w) {
            if (isset($names[$w])) {
                $days[] = $names[$w];
            }
        }

        return in_array($isoDay, $days, true);
    }

    // Küçük harf, aksansız, yalnızca harf/rakam ve tek boşluk.
    public static function norm(string $s): string
    {
        $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i']);
        $s = strtr(mb_strtolower($s, 'UTF-8'), ['ç' => 'c', 'ğ' => 'g', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u']);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    // Sözcük başı eşleşmesi: "sikayet" → "sikayetim", "sikayetler". Tek sözcüklük uzun köklerde
    // küçük yazım hataları da tolere edilir ("sikayat", "iletism").
    private static function any(string $t, array $stems): bool
    {
        $tokens = explode(' ', $t);
        foreach ($stems as $stem) {
            if (str_contains(' '.$t, ' '.$stem)) {
                return true;
            }
            $len = strlen($stem);
            if ($len >= 5 && !str_contains($stem, ' ') && !ctype_digit($stem)) {
                $limit = $len >= 8 ? 2 : 1;
                foreach ($tokens as $token) {
                    if (strlen($token) >= $len - 1 && levenshtein(substr($token, 0, $len), $stem) <= $limit) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
