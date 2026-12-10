<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintComment;
use App\Models\Line;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Topluluk listesi: "Güncel" ve "Çözülenler" sekmeleri ile süre filtresi.
class ComplaintTabsTest extends TestCase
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

    private function user(): User
    {
        return User::factory()->create();
    }

    private function complaint(string $title, array $override = []): Complaint
    {
        $line = Line::firstOrCreate(
            ['code' => 'BRT93'],
            ['name' => 'Test', 'transport_type' => 'Otobüs', 'is_active' => true]
        );
        $complaint = new Complaint();
        $complaint->forceFill(array_merge([
            'user_id' => $this->user()->id,
            'title' => $title,
            'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs geç geldi.',
            'line_id' => $line->id,
            'status' => 'Beklemede',
        ], $override))->save();

        return $complaint;
    }

    private function titles(string $query): array
    {
        return collect($this->getJson('/api/complaints'.$query)->assertOk()->json('data'))
            ->pluck('title')->sort()->values()->all();
    }

    public function test_tabs_split_open_and_closed_complaints(): void
    {
        $this->complaint('acik');
        $this->complaint('onay-bekliyor', ['status' => 'Çözüldü', 'resolution_state' => 'pending', 'resolved_at' => now()]);
        $this->complaint('onaylandi', ['status' => 'Çözüldü', 'resolution_state' => 'confirmed', 'resolved_at' => now()]);
        $this->complaint('eski-cozum', ['status' => 'Çözüldü']);
        $this->complaint('reddedildi', ['status' => 'Reddedildi']);
        Sanctum::actingAs($this->user());

        $this->assertSame(['acik', 'onay-bekliyor'], $this->titles(''));
        $this->assertSame(['acik', 'onay-bekliyor'], $this->titles('?tab=current'));
        $this->assertSame(['eski-cozum', 'onaylandi'], $this->titles('?tab=resolved'));
        $this->getJson('/api/complaints?tab=hepsi')->assertStatus(422);
    }

    public function test_period_filters_by_creation_or_resolution_date(): void
    {
        $this->complaint('bugun', ['created_at' => now()->subHours(3)]);
        $this->complaint('gecen-hafta', ['created_at' => now()->subDays(5)]);
        $this->complaint('gecen-ay', ['created_at' => now()->subDays(20)]);
        $this->complaint('eski', ['created_at' => now()->subDays(90)]);
        // Eski açılmış ama dün çözülmüş: çözülenlerde "son 24 saat"e girer.
        $this->complaint('dun-cozuldu', [
            'created_at' => now()->subDays(40), 'status' => 'Çözüldü',
            'resolution_state' => 'confirmed', 'resolved_at' => now()->subHours(20),
        ]);
        $this->complaint('cok-once-cozuldu', [
            'created_at' => now()->subDays(80), 'status' => 'Çözüldü',
            'resolution_state' => 'confirmed', 'resolved_at' => now()->subDays(60),
        ]);
        Sanctum::actingAs($this->user());

        $this->assertSame(['bugun'], $this->titles('?period=day'));
        $this->assertSame(['bugun', 'gecen-hafta'], $this->titles('?period=week'));
        $this->assertSame(['bugun', 'gecen-ay', 'gecen-hafta'], $this->titles('?period=month'));
        $this->assertCount(4, $this->titles('?period=all'));
        $this->assertSame(['dun-cozuldu'], $this->titles('?tab=resolved&period=day'));
        // 30 günden eski çözüm arşive kalkar; "tümü" seçilse de listelenmez.
        $this->assertSame(['dun-cozuldu'], $this->titles('?tab=resolved'));

        $response = $this->getJson('/api/complaints?tab=resolved&period=day')->assertOk();
        $this->assertSame(39, $response->json('data.0.resolution_days'));
        $this->assertSame(1, $response->json('summary.resolved_last_30_days'));
        $this->assertEquals(39.2, $response->json('summary.average_resolution_days'));
    }

    public function test_old_resolutions_are_archived_but_not_deleted(): void
    {
        $owner = $this->user();
        $old = $this->complaint('arsivlik', [
            'user_id' => $owner->id, 'status' => 'Çözüldü',
            'resolution_state' => 'confirmed', 'resolved_at' => now()->subDays(31),
        ]);

        Sanctum::actingAs($this->user());
        $this->assertSame([], $this->titles('?tab=resolved'));
        $this->getJson("/api/complaints/{$old->id}")->assertNotFound();

        Sanctum::actingAs($owner);
        $this->getJson("/api/complaints/{$old->id}")->assertOk();

        $staff = $this->user();
        $staff->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($staff);
        $this->getJson("/api/complaints/{$old->id}")->assertOk();
        $this->assertContains($old->id, array_column($this->getJson('/api/admin/complaints')->json('data'), 'id'));
        $this->assertDatabaseHas('complaints', ['id' => $old->id]);
    }

    public function test_resolved_complaints_are_readable_but_closed_for_comments(): void
    {
        $closed = $this->complaint('onaylandi', ['status' => 'Çözüldü', 'resolution_state' => 'confirmed', 'resolved_at' => now()]);
        $rejected = $this->complaint('reddedildi', ['status' => 'Reddedildi']);
        $comment = ComplaintComment::create(['complaint_id' => $closed->id, 'user_id' => $closed->user_id, 'comment' => 'Eski yorum']);
        Sanctum::actingAs($this->user());

        $this->getJson("/api/complaints/{$closed->id}")->assertOk();
        $this->getJson("/api/complaints/{$closed->id}/comments")->assertOk();
        $this->postJson("/api/complaints/{$closed->id}/comments", ['comment' => 'Yeni yorum'])->assertForbidden();
        $this->postJson("/api/comments/{$comment->id}/reaction", ['reaction' => 'like'])->assertForbidden();

        // Topluluğa kapalı şikayete id ile yorum yazılamaz.
        $this->getJson("/api/complaints/{$rejected->id}")->assertNotFound();
        $this->postJson("/api/complaints/{$rejected->id}/comments", ['comment' => 'Deneme'])->assertNotFound();
    }

    public function test_map_pins_can_be_filtered_by_period_without_login(): void
    {
        $at = ['latitude' => 41.63, 'longitude' => 32.33];
        $this->complaint('bugun', $at + ['created_at' => now()->subHours(2)]);
        $this->complaint('gecen-hafta', $at + ['created_at' => now()->subDays(5)]);
        $this->complaint('eski', $at + ['created_at' => now()->subDays(60)]);

        $this->assertCount(3, $this->getJson('/api/map/complaints')->assertOk()->json('data'));
        $this->assertCount(1, $this->getJson('/api/map/complaints?period=day')->json('data'));
        $this->assertCount(2, $this->getJson('/api/map/complaints?period=week')->json('data'));
        $this->assertCount(2, $this->getJson('/api/map/complaints?period=month')->json('data'));
        $this->getJson('/api/map/complaints?period=yil')->assertStatus(422);
    }
}
