<?php

namespace App\Support;

/**
 * Basit, açıklanabilir "akıllı" kurallar:
 *  - metinden kategori önerisi,
 *  - güvenlik / erişilebilirlik kelimeleri ve destek sayısına göre öncelik.
 * Anahtar kelimeler kök halindedir; "kaza" → "kazası", "kazada" da eşleşir.
 */
class ComplaintInsights
{
    // Kategori → anahtar kelime kökleri (önce gelen kategori eşitlikte kazanır).
    public const CATEGORY_KEYWORDS = [
        'Şoför Davranışı' => ['şoför', 'sürücü', 'kaptan', 'kaba', 'bağır', 'hakaret', 'telefonla konuş', 'hızlı kullan', 'ani fren', 'durmadan geç', 'durmadı', 'sigara'],
        'Sefer Gecikmesi' => ['gecik', 'geç gel', 'geç kal', 'bekle', 'saatinde', 'saatinden', 'erken geç', 'sefer iptal', 'gelmedi', 'kaçırdık', 'kaçırdım'],
        'Yoğunluk' => ['kalabalık', 'tıklım', 'yoğun', 'dolu', 'sığmı', 'ayakta', 'ek sefer', 'yer yok', 'binemedi', 'binemedik'],
        'Araç Temizliği' => ['kirli', 'temiz', 'koku', 'çöp', 'leke', 'pis', 'toz', 'havalandır'],
        'Durak Sorunu' => ['durak', 'sundurma', 'oturak', 'bank', 'aydınlat', 'tabela', 'çizelge', 'peron'],
        'Güzergah Sorunu' => ['güzergah', 'güzergâh', 'rota', 'aktarma', 'hat değiş', 'uğramıyor', 'uğramadı', 'yol değiş'],
    ];

    // Öncelik gerektiren konular: [kök => okunur neden].
    public const URGENT_KEYWORDS = [
        'kaza' => 'kaza', 'çarp' => 'çarpma', 'yaralan' => 'yaralanma', 'tehlike' => 'tehlike',
        'yangın' => 'yangın', 'duman' => 'duman', 'kavga' => 'kavga', 'taciz' => 'taciz',
        'saldır' => 'saldırı', 'fren tut' => 'fren arızası', 'kapı sıkış' => 'kapıya sıkışma',
        'sıkıştı' => 'kapıya sıkışma', 'düştü' => 'düşme', 'düşt' => 'düşme', 'bayıl' => 'sağlık sorunu',
        'engelli' => 'erişilebilirlik', 'rampa' => 'erişilebilirlik', 'tekerlekli sandalye' => 'erişilebilirlik', 'bebek araba' => 'erişilebilirlik',
        'hamile' => 'hassas yolcu', 'çocuk unut' => 'hassas yolcu',
    ];

    // Bu kadar üye destekleyince şikayet öncelikli sayılır.
    public const SUPPORT_THRESHOLD = 3;

    public static function normalize(?string $text): string
    {
        // Türkçe büyük harfler: "I" → "ı", "İ" → "i" (mb_strtolower bunları yanlış çevirir).
        return mb_strtolower(strtr((string) $text, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');
    }

    /** @return array{category: string|null, keyword: string|null} */
    public static function suggestCategory(?string $text): array
    {
        $t = self::normalize($text);
        $best = null;
        $bestScore = 0;
        $bestWord = null;
        foreach (self::CATEGORY_KEYWORDS as $category => $words) {
            $hits = array_values(array_filter($words, fn ($w) => str_contains($t, $w)));
            if (count($hits) > $bestScore) {
                [$best, $bestScore, $bestWord] = [$category, count($hits), $hits[0]];
            }
        }

        return ['category' => $best, 'keyword' => $bestWord];
    }

    /** @return string[] Okunur öncelik nedenleri; boşsa öncelikli değildir. */
    public static function urgencyReasons(?string $title, ?string $description, int $supportCount = 0): array
    {
        $t = self::normalize($title.' '.$description);
        $reasons = [];
        foreach (self::URGENT_KEYWORDS as $stem => $reason) {
            if (str_contains($t, $stem)) {
                $reasons[$reason] = true;
            }
        }
        $reasons = array_keys($reasons);
        if ($supportCount >= self::SUPPORT_THRESHOLD) {
            $reasons[] = "{$supportCount} kişi destekledi";
        }

        return $reasons;
    }
}
