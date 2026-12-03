<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Line;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Personel analizi: trend ve hat/kategori bazında çözüm süresi.
class AnalyticsTest extends TestCase
{
    use UsesIsolatedSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createIsolatedSchema();
        config(['services.firebase.project_id' => null, 'services.firebase.credentials' => null]);
    }

    protected function tearDown(): void
    {
        try {
            $this->dropIsolatedSchema();
        } finally {
            parent::tearDown();
        }
    }

    private function complaint(Line $line, string $category, array $override): void
    {
        $c = new Complaint();
        $c->timestamps = false;
        $c->forceFill(array_merge([
            'title' => 't', 'description' => 'd', 'category' => $category, 'line_id' => $line->id,
            'status' => 'Beklemede', 'updated_at' => now(),
        ], $override))->save();
    }

    public function test_only_staff_can_read_analytics(): void
    {
        $this->getJson('/api/admin/analytics')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/admin/analytics')->assertForbidden();
    }

    public function test_trend_and_resolution_times(): void
    {
        $a = Line::create(['code' => 'BRT91', 'name' => 'A', 'transport_type' => 'Otobüs', 'is_active' => true]);
        $b = Line::create(['code' => 'BRT92', 'name' => 'B', 'transport_type' => 'Otobüs', 'is_active' => true]);
        // BRT91: 1 ve 3 günde çözüldü (ort. 2), BRT92: 6 günde (ort. 6) + 1 açık.
        $this->complaint($a, 'Yoğunluk', ['created_at' => now()->subDays(5), 'status' => 'Çözüldü', 'resolved_at' => now()->subDays(4)]);
        $this->complaint($a, 'Yoğunluk', ['created_at' => now()->subDays(6), 'status' => 'Çözüldü', 'resolved_at' => now()->subDays(3), 'resolution_state' => 'confirmed']);
        $this->complaint($b, 'Durak Sorunu', ['created_at' => now()->subDays(8), 'status' => 'Çözüldü', 'resolved_at' => now()->subDays(2)]);
        $this->complaint($b, 'Durak Sorunu', ['created_at' => now()->subDays(20)]);
        // Pencere dışı: 100 gün önce yazılıp çözülmüş.
        $this->complaint($a, 'Yoğunluk', ['created_at' => now()->subDays(100), 'status' => 'Çözüldü', 'resolved_at' => now()->subDays(99)]);

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($staff);

        $data = $this->getJson('/api/admin/analytics?days=30')->assertOk()->json('data');
        $this->assertSame('day', $data['grouping']);
        $this->assertCount(30, $data['trend']);
        $this->assertSame(4, array_sum(array_column($data['trend'], 'created')));
        $this->assertSame(3, array_sum(array_column($data['trend'], 'resolved')));
        $this->assertSame(['created' => 4, 'resolved' => 3, 'open_now' => 1, 'oldest_open_days' => 20],
            array_intersect_key($data['summary'], array_flip(['created', 'resolved', 'open_now', 'oldest_open_days'])));
        $this->assertEquals(3.3, $data['summary']['average_resolution_days']);

        // En yavaş hat en üstte.
        $this->assertSame(['BRT92', 'BRT91'], array_column($data['resolution_by_line'], 'key'));
        $this->assertEquals(6.0, $data['resolution_by_line'][0]['average_days']);
        $this->assertSame(1, $data['resolution_by_line'][0]['open']);
        $this->assertEquals(2.0, $data['resolution_by_line'][1]['average_days']);
        $this->assertSame('Durak Sorunu', $data['resolution_by_category'][0]['key']);

        $yearly = $this->getJson('/api/admin/analytics?days=365')->assertOk()->json('data');
        $this->assertSame('week', $yearly['grouping']);
        $this->assertSame(5, array_sum(array_column($yearly['trend'], 'created')));
        $this->getJson('/api/admin/analytics?days=12')->assertStatus(422);
    }
}
