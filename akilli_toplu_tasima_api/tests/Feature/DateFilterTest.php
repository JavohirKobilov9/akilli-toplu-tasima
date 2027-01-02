<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Line;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Takvimden seçilen tek günün şikayetleri (Bartın saatine göre): harita ve topluluk listesi.
class DateFilterTest extends TestCase
{
    use UsesIsolatedSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createIsolatedSchema();
    }

    protected function tearDown(): void
    {
        try {
            $this->dropIsolatedSchema();
        } finally {
            parent::tearDown();
        }
    }

    private function make(Line $line, int $userId, string $title, string $createdUtc): void
    {
        $c = new Complaint();
        $c->timestamps = false;
        $c->forceFill(['user_id' => $userId, 'title' => $title, 'category' => 'Diğer', 'description' => 'Metin metin metin.',
            'status' => 'Beklemede', 'line_id' => $line->id, 'latitude' => 41.63, 'longitude' => 32.33,
            'created_at' => $createdUtc, 'updated_at' => $createdUtc])->save();
    }

    public function test_single_day_filter_uses_istanbul_day_on_map_and_community_list(): void
    {
        $line = Line::create(['code' => 'BRT1', 'name' => 'Merkez', 'transport_type' => 'Otobüs', 'is_active' => true]);
        $user = User::factory()->create();
        // 21 Aralık Bartın saatiyle: 20 Aralık 21:00 UTC ile 21 Aralık 20:59 UTC arası.
        $this->make($line, $user->id, 'Gece yarısından sonra', '2026-12-20 21:30:00');
        $this->make($line, $user->id, 'Gün içinde', '2026-12-21 10:00:00');
        $this->make($line, $user->id, 'Bir önceki gün', '2026-12-20 20:59:00');
        $this->make($line, $user->id, 'Bir sonraki gün', '2026-12-21 21:00:00');

        $pins = $this->getJson('/api/map/complaints?date=2026-12-21')->assertOk()->json('data');
        $this->assertCount(2, $pins);

        Sanctum::actingAs($user);
        $titles = collect($this->getJson('/api/complaints?tab=current&date=2026-12-21')->assertOk()->json('data'))->pluck('title')->sort()->values()->all();
        $this->assertSame(['Gece yarısından sonra', 'Gün içinde'], $titles);

        $this->getJson('/api/map/complaints?date=21.12.2026')->assertStatus(422);
        $this->assertCount(4, $this->getJson('/api/map/complaints')->json('data'));
    }
}
