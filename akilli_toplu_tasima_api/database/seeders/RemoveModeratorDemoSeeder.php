<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

// ModeratorDemoSeeder'ın eklediği sentetik kullanıcıları, şikayetlerini, mesajlarını ve puanlarını siler.
class RemoveModeratorDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Silinen sentetik kullanıcı: ' . ModeratorDemoSeeder::remove());
    }
}
