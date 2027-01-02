<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Line;
use App\Models\User;
use App\Support\VehiclePlate;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Şikayette isteğe bağlı otobüs plakası: doğrulama, tek biçim, personel listesi ve analiz.
class VehiclePlateTest extends TestCase
{
    use UsesIsolatedSchema;

    private Line $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createIsolatedSchema();
        config(['services.firebase.project_id' => null, 'services.firebase.credentials' => null]);
        $this->line = Line::create(['code' => 'BRT1', 'name' => 'Merkez - Kozcağız', 'transport_type' => 'Otobüs', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        try {
            $this->dropIsolatedSchema();
        } finally {
            parent::tearDown();
        }
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'title' => 'Otobüs durakta durmadı',
            'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs durakta bekleyen yolcuları almadan geçip gitti.',
            'line_id' => $this->line->id,
        ], $override);
    }

    public function test_plate_is_normalized_and_validated(): void
    {
        $this->assertSame('74ABC123', VehiclePlate::normalize(' 74 abc-123 '));
        $this->assertSame('74A1234', VehiclePlate::normalize('74.a.1234'));
        $this->assertSame('74 ABC 123', VehiclePlate::format('74ABC123'));
        foreach (['ABC123', '99 ABC 123', '74 ABC 1', '74 ABCD 123', '74 ÇAB 123', '74 123 ABC', '00 AB 123'] as $bad) {
            $this->assertNull(VehiclePlate::normalize($bad), $bad);
        }
    }

    public function test_complaint_can_be_created_with_or_without_plate(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/complaints', $this->payload(['vehicle_plate' => '74 abc 123']))
            ->assertStatus(201)->assertJsonPath('data.vehicle_plate', '74ABC123');
        $this->postJson('/api/complaints', $this->payload())
            ->assertStatus(201)->assertJsonPath('data.vehicle_plate', null);
        $this->postJson('/api/complaints', $this->payload(['vehicle_plate' => '']))
            ->assertStatus(201)->assertJsonPath('data.vehicle_plate', null);

        $this->postJson('/api/complaints', $this->payload(['vehicle_plate' => 'bartın otobüsü']))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_plate');
        $this->assertDatabaseCount('complaints', 3);
    }

    public function test_title_is_optional_and_generated_from_category_and_line(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $payload = $this->payload(['vehicle_plate' => '74 ABC 123']);
        unset($payload['title']);

        $this->postJson('/api/complaints', $payload)->assertStatus(201)
            ->assertJsonPath('data.title', 'Sefer Gecikmesi - BRT1');
        $this->postJson('/api/complaints', $this->payload())->assertStatus(201)
            ->assertJsonPath('data.title', 'Otobüs durakta durmadı');
    }

    public function test_staff_list_shows_plate_and_analytics_ranks_vehicles(): void
    {
        $user = User::factory()->create();
        foreach (['74ABC123', '74ABC123', '74ABC123', '74DE456', null] as $i => $plate) {
            $c = new Complaint();
            $c->forceFill(['user_id' => $user->id, 'title' => "Şikayet $i", 'category' => 'Diğer', 'description' => 'Metin metin metin.',
                'status' => $i === 0 ? 'Çözüldü' : 'Beklemede', 'line_id' => $this->line->id, 'vehicle_plate' => $plate])->save();
        }

        $mod = User::factory()->create();
        $mod->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($mod);

        $list = $this->getJson('/api/admin/complaints')->assertOk()->json('data');
        $this->assertContains('74ABC123', array_column($list, 'vehicle_plate'));

        $vehicles = $this->getJson('/api/admin/analytics?days=30')->assertOk()->json('data.complaints_by_vehicle');
        $this->assertCount(2, $vehicles);
        $this->assertSame('74 ABC 123', $vehicles[0]['plate']);
        $this->assertSame(3, $vehicles[0]['complaints']);
        $this->assertSame(2, $vehicles[0]['open']);
        $this->assertSame(['BRT1'], $vehicles[0]['lines']);
        $this->assertSame('74 DE 456', $vehicles[1]['plate']);
    }
}
