<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Line;
use App\Models\User;
use App\Support\ComplaintInsights;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Benzer şikayet uyarısı, "Ben de yaşıyorum" desteği, kategori önerisi ve öncelik.
class ComplaintSupportTest extends TestCase
{
    use UsesIsolatedSchema;

    private Line $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createIsolatedSchema();
        config(['services.firebase.project_id' => null, 'services.firebase.credentials' => null]);
        $this->line = Line::create(['code' => 'BRT93', 'name' => 'Test', 'transport_type' => 'Otobüs', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        try {
            $this->dropIsolatedSchema();
        } finally {
            parent::tearDown();
        }
    }

    private function complaint(array $override = []): Complaint
    {
        $c = new Complaint();
        $c->forceFill(array_merge([
            'user_id' => User::factory()->create()->id, 'title' => 'Otobüs gecikti', 'description' => 'Sabah geç geldi.',
            'category' => 'Sefer Gecikmesi', 'line_id' => $this->line->id, 'status' => 'Beklemede',
            'latitude' => 41.6350, 'longitude' => 32.3370,
        ], $override))->save();

        return $c;
    }

    public function test_category_suggestion_and_urgency_rules(): void
    {
        $this->assertSame('Yoğunluk', ComplaintInsights::suggestCategory('Araç çok KALABALIK, ayakta kaldık')['category']);
        $this->assertSame('Araç Temizliği', ComplaintInsights::suggestCategory('Koltuklar çok kirli')['category']);
        $this->assertSame('Şoför Davranışı', ComplaintInsights::suggestCategory('ŞOFÖR yolculara bağırdı')['category']);
        $this->assertNull(ComplaintInsights::suggestCategory('Merhaba')['category']);

        $this->assertSame(['kaza'], ComplaintInsights::urgencyReasons('Kazası oldu', 'Durakta küçük bir kaza'));
        $this->assertSame(['erişilebilirlik'], ComplaintInsights::urgencyReasons('Rampa', 'Engelli rampası açılmadı'));
        $this->assertSame([], ComplaintInsights::urgencyReasons('Gecikme', 'Otobüs geç geldi', 2));
        $this->assertSame(['3 kişi destekledi'], ComplaintInsights::urgencyReasons('Gecikme', 'Otobüs geç geldi', 3));

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/complaints/suggest-category', ['text' => 'Durakta oturak yok'])
            ->assertOk()->assertJsonPath('data.category', 'Durak Sorunu');
    }

    public function test_similar_lists_nearby_open_complaints_first(): void
    {
        $far = $this->complaint(['title' => 'uzak', 'latitude' => 41.70, 'longitude' => 32.40]);
        $near = $this->complaint(['title' => 'yakin', 'latitude' => 41.6351, 'longitude' => 32.3371]);
        $this->complaint(['title' => 'baska-kategori', 'category' => 'Yoğunluk']);
        $this->complaint(['title' => 'eski', 'created_at' => now()->subDays(40)]);
        $this->complaint(['title' => 'cozuldu', 'status' => 'Çözüldü', 'resolution_state' => 'confirmed']);
        $me = User::factory()->create();
        $this->complaint(['title' => 'kendi', 'user_id' => $me->id]);
        Sanctum::actingAs($me);

        $res = $this->getJson("/api/complaints/similar?line_id={$this->line->id}&category=Sefer%20Gecikmesi&latitude=41.635&longitude=32.337")
            ->assertOk();
        $this->assertSame(['yakin', 'uzak'], array_column($res->json('data'), 'title'));
        $this->assertTrue($res->json('data.0.near'));
        $this->assertFalse($res->json('data.1.near'));
        $this->assertLessThan(50, $res->json('data.0.distance_m'));
        $this->assertStringNotContainsString('user_id', $res->getContent());
    }

    public function test_support_rules_and_counts(): void
    {
        $open = $this->complaint();
        $owner = User::find($open->user_id);
        $closed = $this->complaint(['status' => 'Çözüldü', 'resolution_state' => 'confirmed']);
        $member = User::factory()->create();

        Sanctum::actingAs($member);
        $this->postJson("/api/complaints/{$open->id}/support")->assertOk()
            ->assertJsonPath('data.support_count', 1)->assertJsonPath('data.supported_by_me', true);
        // Tekrar desteklemek sayıyı artırmaz.
        $this->postJson("/api/complaints/{$open->id}/support")->assertOk()->assertJsonPath('data.support_count', 1);
        $this->postJson("/api/complaints/{$closed->id}/support")->assertStatus(422);
        $this->getJson("/api/complaints/{$open->id}")->assertJsonPath('data.support_count', 1)->assertJsonPath('data.supported_by_me', true);
        $row = collect($this->getJson('/api/complaints')->json('data'))->firstWhere('id', $open->id);
        $this->assertSame(1, $row['support_count']);
        $this->assertTrue($row['supported_by_me']);
        $this->deleteJson("/api/complaints/{$open->id}/support")->assertOk()->assertJsonPath('data.support_count', 0);

        Sanctum::actingAs($owner);
        $this->postJson("/api/complaints/{$open->id}/support")->assertStatus(422);

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($staff);
        $this->postJson("/api/complaints/{$open->id}/support")->assertForbidden();
    }

    public function test_supporters_are_notified_only_when_resolution_is_final(): void
    {
        $owner = User::factory()->create();
        $complaint = $this->complaint(['user_id' => $owner->id, 'title' => 'Akşam seferi gelmedi']);
        $supporter = User::factory()->create();
        $other = User::factory()->create();
        $complaint->supporters()->attach($supporter->id);

        // Personel "Çözüldü" der: destekleyene henüz haber gitmez (sahip onayı bekleniyor).
        $complaint->forceFill([
            'status' => 'Çözüldü', 'resolution_state' => 'pending', 'resolved_at' => now(),
            'resolution_note' => 'Sefer saatleri yeniden düzenlendi.',
        ])->save();
        $this->assertDatabaseMissing('complaint_notifications', ['user_id' => $supporter->id]);

        // Sahip onaylar: destekleyen bildirim alır, başkası almaz.
        Sanctum::actingAs($owner);
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])->assertOk();
        $this->assertDatabaseHas('complaint_notifications', [
            'user_id' => $supporter->id, 'complaint_id' => $complaint->id, 'title' => 'Desteklediğiniz şikayet çözüldü',
        ]);
        $this->assertDatabaseMissing('complaint_notifications', ['user_id' => $other->id]);
        $this->assertSame(1, \App\Models\ComplaintNotification::where('user_id', $supporter->id)->count());

        // Destekleyen bildirime dokununca çözülen şikayeti açabilir.
        Sanctum::actingAs($supporter);
        $this->getJson("/api/complaints/{$complaint->id}")->assertOk();
        $note = $this->getJson('/api/notifications')->assertOk()->assertJsonPath('unread_count', 1)->json('data.data.0');
        $this->assertStringContainsString('Sefer saatleri yeniden düzenlendi.', $note['message']);
    }

    public function test_supporters_are_notified_when_resolution_auto_closes(): void
    {
        $complaint = $this->complaint();
        $supporter = User::factory()->create();
        $complaint->supporters()->attach($supporter->id);
        $complaint->forceFill(['status' => 'Çözüldü', 'resolution_state' => 'pending', 'resolved_at' => now()->subDays(8)])->save();

        $this->artisan('complaints:auto-close-resolved')->assertSuccessful();
        $this->artisan('complaints:auto-close-resolved')->assertSuccessful();

        $this->assertSame(1, \App\Models\ComplaintNotification::where('user_id', $supporter->id)
            ->where('complaint_id', $complaint->id)->count());
    }

    public function test_deleted_complaint_returns_turkish_message(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/complaints/999999')->assertNotFound()
            ->assertJsonPath('message', 'Bu şikayet bulunamadı; silinmiş olabilir.');
        $this->postJson('/api/complaints/999999/support')->assertNotFound()
            ->assertJsonPath('message', 'Bu şikayet bulunamadı; silinmiş olabilir.');
    }

    public function test_admin_list_marks_urgent_complaints(): void
    {
        $urgent = $this->complaint(['title' => 'Kapıya sıkıştı', 'description' => 'Çocuk kapı sıkışması yaşadı, tehlikeli.']);
        $popular = $this->complaint();
        foreach (range(1, 3) as $i) {
            $popular->supporters()->attach(User::factory()->create()->id);
        }
        $done = $this->complaint(['title' => 'Kaza', 'status' => 'Çözüldü']);
        $plain = $this->complaint();

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($staff);
        $rows = collect($this->getJson('/api/admin/complaints')->assertOk()->json('data'))->keyBy('id');

        $this->assertContains('tehlike', $rows[$urgent->id]['urgent_reasons']);
        $this->assertSame(['3 kişi destekledi'], $rows[$popular->id]['urgent_reasons']);
        $this->assertSame(3, $rows[$popular->id]['support_count']);
        $this->assertSame([], $rows[$done->id]['urgent_reasons']);
        $this->assertSame([], $rows[$plain->id]['urgent_reasons']);
    }
}
