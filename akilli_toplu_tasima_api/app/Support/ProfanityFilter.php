<?php

namespace App\Support;

/**
 * config/profanity.php içindeki yasaklı kelime ve ifadeleri kontrol eder.
 * Metni yalnızca karşılaştırma için standartlaştırır, değiştirmez.
 */
class ProfanityFilter
{
    public static function contains(string $text): bool
    {
        $searchable = ' ' . self::normalize($text) . ' ';

        foreach (config('profanity.words', []) as $word) {
            $normalized = self::normalize($word);
            if ($normalized === '') {
                continue;
            }
            if (str_contains($searchable, ' ' . $normalized . ' ')) {
                return true;
            }
        }

        return false;
    }

    private static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = str_replace(['ç', 'ğ', 'ı', 'ö', 'ş', 'ü'], ['c', 'g', 'i', 'o', 's', 'u'], $text);
        $text = preg_replace('/[^a-z0-9\s]/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }
}
