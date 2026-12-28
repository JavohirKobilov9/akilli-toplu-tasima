<?php

namespace App\Support;

/**
 * Türkiye plakası: il kodu (01-81) + 1-3 harf + 2-4 rakam. Örnek: 74 ABC 123.
 * Boşluk, tire ve nokta ile küçük harf fark etmez; saklanan biçim boşluksuz ve büyük harftir.
 */
class VehiclePlate
{
    // Geçersizse null; geçerliyse "74ABC123".
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $plate = mb_strtoupper(preg_replace('/[\s.\-_]+/u', '', $input) ?? '', 'UTF-8');

        return preg_match('/^(0[1-9]|[1-7][0-9]|8[01])[A-Z]{1,3}[0-9]{2,4}$/', $plate) === 1 ? $plate : null;
    }

    // Ekranda gösterilen biçim: "74 ABC 123".
    public static function format(?string $stored): ?string
    {
        if ($stored === null || !preg_match('/^(\d{2})([A-Z]{1,3})(\d{2,4})$/', $stored, $m)) {
            return $stored;
        }

        return "{$m[1]} {$m[2]} {$m[3]}";
    }
}
