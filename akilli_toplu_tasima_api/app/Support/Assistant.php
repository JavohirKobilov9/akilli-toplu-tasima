<?php

namespace App\Support;

use App\Models\Line;
use App\Models\Stop;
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

    public static function reply(string $message): array
    {
        $t = self::norm($message);

        if ($t === '') {
            return self::help();
        }
        if (self::any($t, ['acil', '112', 'yarala', 'ambulans'])) {
            return self::answer(
                'Can güvenliğini tehdit eden bir durum varsa şikayet yazmayın, hemen '.config('kurum.acil').'’yi arayın.',
                ['Şikayet nasıl yapılır?', 'İletişim bilgileri']
            );
        }
        if (self::any($t, ['iletisim', 'telefon', 'adres', 'eposta', 'e posta', 'mail', 'ulas', 'belediye'])) {
            return self::contact();
        }
        if (self::any($t, ['sifre', 'parola', 'giris yap', 'kayit ol', 'uye ol', 'hesap'])) {
            return self::answer(
                "Şifrenizi unuttuysanız giriş ekranında “Şifremi unuttum”u seçin; e-postanıza ya da telefonunuza bir kod gönderilir.\n"
                ."Üye değilseniz “Kayıt ol” ile hesap açabilirsiniz. Güvenlik için 3 kez yanlış şifre girerseniz şifrenizi sıfırlamanız gerekir.",
                ['Şikayet nasıl yapılır?'],
                ['label' => 'Giriş yap', 'href' => '/sikayetler']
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
        if (self::any($t, ['sikayet']) && self::any($t, ['durum', 'takip', 'ne zaman', 'cevap', 'sonuc', 'yanit', 'cozul', 'ilerle', 'bekl'])) {
            return self::answer(
                "Şikayetinizin durumunu “Şikayetlerim” bölümünden görebilirsiniz: Beklemede → İnceleniyor → Çözüldü ya da Reddedildi. "
                ."Durum değiştikçe bildirim alırsınız, ilgili moderatörle mesajlaşabilirsiniz.\n"
                .'Çözüm bildirilirse sizden onay istenir; 7 gün yanıt vermezseniz şikayet kendiliğinden kapanır.',
                ['Şikayet durumları ne demek?', 'İletişim bilgileri'],
                ['label' => 'Şikayetlerim', 'href' => '/sikayetler']
            );
        }
        if (self::any($t, ['sikayet', 'bildir', 'oneri'])) {
            return self::answer(
                "Şikayet ya da öneri göndermek için:\n1. Giriş yapın ya da kayıt olun.\n2. “Şikayet oluştur” bölümünden hattı, durağı ve kategoriyi seçin.\n"
                ."3. Sorunu kısaca yazın; isterseniz fotoğraf ya da video ekleyip konumu işaretleyin.\n4. Gönderin; durumunu “Şikayetlerim” bölümünden takip edin.",
                ['Şikayetim ne zaman cevaplanır?', 'Şikayet durumları ne demek?'],
                ['label' => 'Şikayet oluştur', 'href' => '/sikayetler']
            );
        }

        if ($line = self::findLine($t)) {
            return self::any($t, ['sefer', 'saat', 'kalk', 'kacta', 'ne zaman', 'sonraki', 'otobus'])
                ? self::departures($line)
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
        );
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
            ['label' => 'Web sitesi', 'href' => config('kurum.web')]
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

        return self::answer($text, ["{$line->code} ne zaman kalkıyor?", 'Şikayet nasıl yapılır?']);
    }

    private static function stopLines(Stop $stop): array
    {
        $lines = $stop->lines()->where('lines.is_active', true)->orderBy('lines.code')->get(['lines.code', 'lines.name']);
        $text = $lines->isEmpty()
            ? "{$stop->name} durağı sistemde kayıtlı, ancak bu durak için hat bilgisi henüz girilmemiş."
            : "{$stop->name} durağından geçen hatlar:\n".$lines->map(fn ($l) => "• {$l->code} · {$l->name}")->implode("\n");

        return self::answer($text, ['Hangi hatlar var?', 'Şikayet nasıl yapılır?']);
    }

    private static function departures(Line $line): array
    {
        $now = now('Europe/Istanbul');
        $rows = DB::table('line_schedules')->where('line_id', $line->id)->get(['service_period', 'direction', 'departure_time']);

        $listFor = function (int $isoDay) use ($rows) {
            $out = [];
            foreach ($rows as $r) {
                if (self::appliesOn((string) $r->service_period, $isoDay)) {
                    $out[$r->direction ?: 'Tek yön'][] = substr((string) $r->departure_time, 0, 5);
                }
            }
            foreach ($out as $d => $times) {
                $out[$d] = array_values(array_unique($times));
                sort($out[$d]);
            }

            return $out;
        };

        $head = "{$line->code} · {$line->name}";
        $today = $listFor($now->dayOfWeekIso);
        $clock = $now->format('H:i');
        $lines = [];
        foreach ($today as $direction => $times) {
            $next = array_slice(array_values(array_filter($times, fn ($x) => $x > $clock)), 0, 4);
            if ($next) {
                $lines[] = "{$direction}: ".implode(', ', $next);
            }
        }
        if ($lines) {
            $text = "{$head}\nBugün ({$clock} itibarıyla) sonraki seferler:\n".implode("\n", $lines);
        } else {
            $tomorrowIso = $now->copy()->addDay()->dayOfWeekIso;
            $first = [];
            foreach ($listFor($tomorrowIso) as $direction => $times) {
                $first[] = "{$direction}: {$times[0]}";
            }
            $text = $head."\nBugün için kalan sefer görünmüyor.".($first
                ? "\nYarın ({$now->copy()->addDay()->locale('tr')->dayName}) ilk seferler:\n".implode("\n", $first)
                : "\nBu hat için sefer saati bilgisi bulunamadı.");
        }

        return self::answer($text."\nSaatler hat çizelgesindeki kalkış saatleridir.", ["{$line->code} hangi duraklardan geçiyor?", 'Şikayet nasıl yapılır?']);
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
        if (preg_match('/\bbrt ?0*(\d{1,2})\b/', $t, $m) || preg_match('/\b0*(\d{1,2}) ?(?:numarali |nolu |no lu )?hat/', $t, $m)) {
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
                    if (str_starts_with($w, $part)) {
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

    // Sözcük başı eşleşmesi: "sikayet" → "sikayetim", "sikayetler".
    private static function any(string $t, array $stems): bool
    {
        foreach ($stems as $stem) {
            if (str_contains(' '.$t, ' '.$stem)) {
                return true;
            }
        }

        return false;
    }
}
