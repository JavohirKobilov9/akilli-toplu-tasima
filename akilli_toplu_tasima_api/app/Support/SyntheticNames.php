<?php

namespace App\Support;

/**
 * Sentetik (deneme) kayıtlar için gerçekçi Türkçe ad soyad üretir.
 */
class SyntheticNames
{
    private const FIRST = [
        'Elif', 'Mehmet', 'Zeynep', 'Berk', 'Selin', 'Ali', 'Ayşe', 'Emre', 'Fatma', 'Burak',
        'Merve', 'Can', 'Esra', 'Oğuz', 'Deniz', 'Hasan', 'Gizem', 'Kerem', 'Büşra', 'Yusuf',
        'Ahmet', 'Hülya', 'Mustafa', 'Derya', 'Serkan', 'Ebru', 'Murat', 'Seda', 'Hakan', 'Tuğba',
        'Kemal', 'Nur', 'Onur', 'Pınar', 'Volkan', 'Cansu', 'İbrahim', 'Gamze', 'Tolga', 'Melike',
        'Furkan', 'Sibel', 'Erkan', 'Aslı', 'Okan', 'Yasemin', 'Umut', 'Dilek', 'Barış', 'Neslihan',
    ];

    private const LAST = [
        'Yılmaz', 'Kaya', 'Demir', 'Şahin', 'Çelik', 'Yıldız', 'Yıldırım', 'Öztürk', 'Aydın', 'Özdemir',
        'Arslan', 'Doğan', 'Kılıç', 'Aslan', 'Çetin', 'Kara', 'Koç', 'Kurt', 'Özkan', 'Şimşek',
        'Polat', 'Erdoğan', 'Güneş', 'Aksoy', 'Karaca', 'Tekin', 'Bulut', 'Korkmaz', 'Uçar', 'Bozkurt',
        'Akın', 'Ateş', 'Turan', 'Güler', 'Sarı', 'Keskin', 'Avcı', 'Tunç', 'Toprak', 'Eren',
    ];

    public static function fullName(): string
    {
        return self::FIRST[array_rand(self::FIRST)] . ' ' . self::LAST[array_rand(self::LAST)];
    }

    // "Ayşe Çelik" -> "ayse.celik"
    public static function emailLocal(string $name): string
    {
        $ascii = strtr(mb_strtolower($name, 'UTF-8'), ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'i̇' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u']);

        return trim(preg_replace('/[^a-z0-9]+/', '.', $ascii), '.');
    }
}
