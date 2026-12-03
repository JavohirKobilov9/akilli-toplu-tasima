<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class ResolvedAndTimelineTest extends TestCase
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

    private function complaint(?User $owner, string $status = 'Beklemede', string $title = 'Otobüs gecikti'): Complaint
    {
        return Complaint::create([
            'user_id' => $owner?->id,
            'title' => $title,
            'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan geç geldi.',
            'status' => $status,
        ]);
    }

    public function test_resolved_complaints_move_to_resolved_tab_and_stay_for_owner_and_staff(): void
    {
        $owner = $this->user();
        $open = $this->complaint($owner, 'Beklemede', 'Açık şikayet');
        $resolved = $this->complaint($owner, 'Çözüldü', 'Çözülmüş şikayet');

        Sanctum::actingAs($this->user());
        $titles = collect($this->getJson('/api/complaints')->assertOk()->json('data'))->pluck('title')->all();
        $this->assertSame(['Açık şikayet'], $titles);

        // Kapanan şikayet "Çözülenler" sekmesinde yer alır ve yalnızca okunur açılır.
        $titles = collect($this->getJson('/api/complaints?tab=resolved')->assertOk()->json('data'))->pluck('title')->all();
        $this->assertSame(['Çözülmüş şikayet'], $titles);
        $this->getJson("/api/complaints/{$resolved->id}")->assertOk();

        Sanctum::actingAs($owner);
        $this->getJson("/api/complaints/{$resolved->id}")->assertOk();
        $this->getJson('/api/my-complaints')->assertOk()->assertJsonCount(2, 'data');

        Sanctum::actingAs($this->user('admin'));
        $this->getJson('/api/admin/complaints')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_timeline_records_creation_and_status_changes_with_actor_only_for_staff(): void
    {
        $owner = $this->user();
        $staff = $this->user('admin');
        $staff->name = 'Ayşe Personel';
        $staff->save();
        $line = \App\Models\Line::create(['code' => 'BRT91', 'name' => 'Test', 'transport_type' => 'Otobüs', 'is_active' => true]);

        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/complaints', [
            'title' => 'Otobüs geç geldi', 'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan yirmi dakika geç geldi.', 'line_id' => $line->id,
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($staff);
        $this->patchJson("/api/complaints/{$id}/status", ['status' => 'İnceleniyor'])->assertOk();
        $this->patchJson("/api/complaints/{$id}/status", ['status' => 'Çözüldü', 'resolution_note' => 'Sorun giderildi.'])->assertOk();

        // Personel adı personele görünür.
        $staffView = $this->getJson("/api/complaints/{$id}/timeline")->assertOk()->assertJsonCount(3, 'data');
        $staffView->assertJsonPath('data.0.type', 'created')
            ->assertJsonPath('data.1.to_status', 'İnceleniyor')
            ->assertJsonPath('data.1.actor_name', 'Ayşe Personel')
            ->assertJsonPath('data.2.from_status', 'İnceleniyor')
            ->assertJsonPath('data.2.to_status', 'Çözüldü');

        // Başka üyenin görünümünde personel adı yoktur.
        Sanctum::actingAs($this->user());
        $public = $this->getJson("/api/complaints/{$id}/timeline")->assertOk();
        $this->assertNull($public->json('data.1.actor_name'));
    }

    public function test_old_complaints_without_events_still_show_a_created_row(): void
    {
        $complaint = $this->complaint($this->user());
        Sanctum::actingAs($this->user());

        $this->getJson("/api/complaints/{$complaint->id}/timeline")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'created');
    }

    public function test_user_message_sends_push_to_staff_devices_only(): void
    {
        $owner = $this->user();
        $staff = $this->user('admin');
        $complaint = $this->complaint($owner);
        $project = 'staff-test';
        $path = 'fake-credentials-not-read';
        config(['services.firebase.project_id' => $project, 'services.firebase.credentials' => $path]);
        Cache::put('fcm-oauth:' . hash('sha256', $project . ':' . $path), 'fake-oauth-token', 100);
        foreach ([[$staff->id, 'staff-device'], [$owner->id, 'owner-device']] as [$uid, $token]) {
            DB::table('push_devices')->insert([
                'user_id' => $uid, 'token' => $token, 'token_hash' => hash('sha256', $token),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'])]);

        Sanctum::actingAs($owner);
        $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => 'Merhaba'])->assertStatus(201);

        // Yalnızca personelin cihazına gider; şikayet sahibinin kendi cihazına gitmez.
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) =>
            $request['message']['token'] === 'staff-device' &&
            $request['message']['data']['type'] === 'staff_message' &&
            $request['message']['data']['complaint_id'] === (string) $complaint->id
        );
    }
}
