<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Line;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Girişsiz ziyaretçi yalnızca harita pinlerini görür; şikayet içeriği üyelere özeldir.
class ComplaintAccessTest extends TestCase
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

    private function user(string $role = 'user'): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();
        return $user;
    }

    private function complaint(?User $owner, array $override = []): Complaint
    {
        $line = Line::firstOrCreate(
            ['code' => 'BRT93'],
            ['name' => 'Test', 'transport_type' => 'Otobüs', 'is_active' => true]
        );
        $complaint = new Complaint();
        $complaint->forceFill(array_merge([
            'user_id' => $owner?->id,
            'title' => 'GIZLI-BASLIK',
            'category' => 'Sefer Gecikmesi',
            'description' => 'GIZLI-ACIKLAMA otobüs geç geldi.',
            'line_id' => $line->id,
            'latitude' => 41.635,
            'longitude' => 32.337,
            'status' => 'Beklemede',
            'moderator_reply' => 'GIZLI-YANIT',
            'media_path' => 'complaints/gizli-dosya.jpg',
            'media_type' => 'photo',
        ], $override))->save();

        return $complaint;
    }

    public function test_anonymous_map_pins_contain_only_the_minimum_fields(): void
    {
        $this->complaint($this->user());

        $response = $this->getJson('/api/map/complaints')->assertOk()->assertJsonCount(1, 'data');

        $this->assertEqualsCanonicalizing(
            ['id', 'category', 'latitude', 'longitude', 'line_code'],
            array_keys($response->json('data.0'))
        );
        $this->assertSame('BRT93', $response->json('data.0.line_code'));
        $this->assertStringNotContainsString('GIZLI', $response->getContent());
        $this->assertStringNotContainsString('gizli-dosya', $response->getContent());
    }

    public function test_map_pins_skip_rejected_closed_and_unlocated_complaints(): void
    {
        $owner = $this->user();
        $open = $this->complaint($owner);
        $pending = $this->complaint($owner, ['status' => 'Çözüldü', 'resolution_state' => 'pending']);
        $this->complaint($owner, ['status' => 'Reddedildi']);
        $this->complaint($owner, ['status' => 'Çözüldü', 'resolution_state' => 'confirmed']);
        $this->complaint($owner, ['latitude' => null, 'longitude' => null]);

        $ids = collect($this->getJson('/api/map/complaints')->json('data'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$open->id, $pending->id], $ids);
    }

    public function test_anonymous_cannot_read_or_write_any_complaint_content(): void
    {
        $complaint = $this->complaint($this->user());
        $base = "/api/complaints/{$complaint->id}";

        foreach ([
            '/api/complaints', $base, "{$base}/timeline", "{$base}/comments",
            "{$base}/media", "{$base}/messages", '/api/my-complaints',
        ] as $url) {
            $response = $this->getJson($url)->assertStatus(401);
            $this->assertStringNotContainsString('GIZLI', $response->getContent(), $url);
        }
        // Var olmayan kayıt da 401 döner; kimliklerin varlığı yoklanamaz.
        $this->getJson('/api/complaints/999999')->assertStatus(401);

        $this->postJson('/api/complaints', [])->assertStatus(401);
        $this->postJson("{$base}/comments", ['comment' => 'selam'])->assertStatus(401);
        $this->postJson("{$base}/messages", ['body' => 'selam'])->assertStatus(401);
        $this->postJson("{$base}/resolution", ['answer' => 'yes'])->assertStatus(401);
    }

    public function test_anonymous_gets_401_even_without_the_accept_header(): void
    {
        $complaint = $this->complaint($this->user());

        foreach (['/api/complaints', "/api/complaints/{$complaint->id}", "/api/complaints/{$complaint->id}/media"] as $url) {
            $this->get($url)->assertStatus(401);
        }
    }

    public function test_guest_endpoints_no_longer_exist(): void
    {
        $complaint = $this->complaint(null, ['guest_name' => 'Misafir Kullanıcı']);
        $id = $complaint->id;

        foreach ([
            '/api/guest/quick-complaints', '/api/guest/complaints', '/api/guest/complaints/request-code',
            '/api/guest/complaints/verify-code', "/api/guest/complaints/{$id}/comments",
            "/api/guest/complaints/{$id}/messages", "/api/guest/complaints/{$id}/resolution",
            '/api/guest/messages/unread',
        ] as $url) {
            $this->postJson($url, [])->assertNotFound();
        }
        $this->getJson("/api/guest/complaints/{$id}/messages")->assertNotFound();
        $this->assertDatabaseCount('complaints', 1);
    }

    public function test_members_can_open_listed_complaints_but_not_hidden_ones_of_others(): void
    {
        $owner = $this->user();
        $listed = $this->complaint($owner);
        $rejected = $this->complaint($owner, ['status' => 'Reddedildi']);

        Sanctum::actingAs($this->user());
        $this->getJson("/api/complaints/{$listed->id}")
            ->assertOk()->assertJsonPath('data.user_display_name', $owner->name);
        foreach (['', '/timeline', '/comments'] as $suffix) {
            $this->getJson("/api/complaints/{$rejected->id}{$suffix}")->assertNotFound();
        }

        foreach ([$owner, $this->user('admin')] as $allowed) {
            Sanctum::actingAs($allowed);
            foreach (['', '/timeline', '/comments'] as $suffix) {
                $this->getJson("/api/complaints/{$rejected->id}{$suffix}")->assertOk();
            }
        }
    }

    public function test_only_synthetic_records_show_their_generated_name(): void
    {
        $synthetic = $this->complaint(null, ['guest_name' => 'Elif', 'is_synthetic' => true]);
        $guest = $this->complaint(null, ['guest_name' => 'Ad Soyad Girilmis']);

        Sanctum::actingAs($this->user());
        $names = collect($this->getJson('/api/complaints')->assertOk()->json('data'))->pluck('user_display_name', 'id');

        $this->assertSame('Elif', $names[$synthetic->id]);
        $this->assertSame('Misafir Kullanıcı', $names[$guest->id]);
        $this->getJson("/api/complaints/{$synthetic->id}")->assertJsonPath('data.user_display_name', 'Elif');
        // Girişsiz pin yanıtında ad yer almaz.
        $this->assertStringNotContainsString('Elif', $this->getJson('/api/map/complaints')->getContent());
    }

    public function test_synthetic_records_do_not_look_like_guests_to_staff(): void
    {
        $this->complaint(null, ['guest_name' => 'Ayşe Çelik', 'is_synthetic' => true]);

        Sanctum::actingAs($this->user('admin'));
        $this->getJson('/api/admin/complaints')->assertOk()
            ->assertJsonPath('data.0.is_guest', false)
            ->assertJsonPath('data.0.user_name', 'Ayşe Çelik');
    }

    public function test_staff_see_old_guest_complaints_but_cannot_message_them(): void
    {
        $this->complaint(null, ['guest_name' => 'Misafir Kullanıcı', 'guest_token_hash' => str_repeat('a', 64)]);

        Sanctum::actingAs($this->user('admin'));
        $this->getJson('/api/admin/complaints')
            ->assertOk()
            ->assertJsonPath('data.0.is_guest', true)
            ->assertJsonPath('data.0.can_message', false);
    }

    public function test_site_login_works_for_members_and_keeps_other_sessions(): void
    {
        $member = $this->user();
        $login = fn (string $client) => $this->postJson('/api/login', [
            'identifier' => $member->email, 'password' => 'password', 'client' => $client,
        ]);

        $login('mobile')->assertOk();
        $login('site')->assertOk()->assertJsonStructure(['token']);
        $login('site')->assertOk();

        $this->assertEqualsCanonicalizing(['flutter-token', 'web-site'], $member->tokens()->pluck('name')->all());
        // Yönetim paneli üyeye kapalı kalır.
        $login('web')->assertStatus(403);
    }

    public function test_staff_logging_in_from_the_site_get_a_panel_session(): void
    {
        foreach (['admin', 'super_admin'] as $role) {
            $staff = $this->user($role);
            $this->postJson('/api/login', ['identifier' => $staff->email, 'password' => 'password', 'client' => 'site'])
                ->assertOk()->assertJsonPath('user.role', $role);
            $this->assertSame(['web-panel'], $staff->tokens()->pluck('name')->all());
        }
    }

    public function test_staff_cannot_create_complaints(): void
    {
        foreach (['admin', 'super_admin'] as $role) {
            Sanctum::actingAs($this->user($role));
            $this->postJson('/api/complaints', [
                'title' => 'Otobüs geç geldi', 'category' => 'Sefer Gecikmesi',
                'description' => 'Otobüs duraktan yirmi dakika geç geldi.', 'line_id' => 1,
            ])->assertStatus(403);
        }
        $this->assertDatabaseCount('complaints', 0);
    }

    // Eski "stop" / "line" metin sütunu dolu bir kayıt personel listesini bozmamalı.
    public function test_admin_list_survives_filled_legacy_text_columns(): void
    {
        $stop = \App\Models\Stop::create(['code' => 'DRK-ESKI', 'name' => 'Gerçek Durak', 'latitude' => 41.635, 'longitude' => 32.337]);
        $withStop = $this->complaint($this->user(), ['stop_id' => $stop->id, 'stop' => 'Eski metin', 'line' => 'Eski hat metni']);
        $textOnly = $this->complaint($this->user(), ['stop' => 'Yalnız metin']);

        Sanctum::actingAs($this->user('admin'));
        $rows = collect($this->getJson('/api/admin/complaints')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(['id' => $stop->id, 'name' => 'Gerçek Durak'], $rows[$withStop->id]['stop']);
        $this->assertSame('BRT93', $rows[$withStop->id]['line']['code']);
        $this->assertNull($rows[$textOnly->id]['stop']);
    }

    public function test_site_registration_creates_a_site_session(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Web Üyesi', 'email' => 'web.uye@example.com', 'password' => 'Sifre12345', 'client' => 'site',
        ])->assertStatus(201)->assertJsonStructure(['token']);

        $user = User::where('email', 'web.uye@example.com')->firstOrFail();
        $this->assertSame(['web-site'], $user->tokens()->pluck('name')->all());
    }
}
