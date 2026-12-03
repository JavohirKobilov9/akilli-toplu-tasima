<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintMessage;
use App\Models\Line;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class LineResponsibilityTest extends TestCase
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

    private function user(string $role = 'user', string $name = null): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        if ($name !== null) {
            $user->name = $name;
        }
        $user->save();
        return $user;
    }

    private function lines(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Line::create([
                'code' => sprintf('BRT%02d', $i), 'name' => "Hat {$i}",
                'transport_type' => 'Otobüs', 'is_active' => true,
            ]);
        }
    }

    public function test_manager_distributes_26_lines_evenly_among_5_staff(): void
    {
        $this->lines(26);
        for ($i = 1; $i <= 5; $i++) {
            $this->user('admin', "Personel {$i}");
        }

        Sanctum::actingAs($this->user('super_admin'));
        $response = $this->postJson('/api/super-admin/lines/distribute-evenly')->assertOk();

        $counts = collect($response->json('data'))->map(fn ($s) => count($s['lines']))->sort()->values()->all();
        $this->assertSame([5, 5, 5, 5, 6], $counts);
        $this->assertSame(0, Line::whereNull('responsible_user_id')->count());

        // Bloklar art arda gelir: ilk personel BRT01..BRT06.
        $first = $response->json('data.0.lines');
        $this->assertSame(['BRT01', 'BRT02', 'BRT03', 'BRT04', 'BRT05', 'BRT06'], $first);
    }

    public function test_only_manager_can_assign_and_target_must_be_active_staff(): void
    {
        $this->lines(2);
        $line = Line::first();
        $staff = $this->user('admin');

        Sanctum::actingAs($staff);
        $this->putJson("/api/super-admin/lines/{$line->id}/responsible", ['user_id' => $staff->id])->assertStatus(403);
        $this->postJson('/api/super-admin/lines/distribute-evenly')->assertStatus(403);

        Sanctum::actingAs($this->user('super_admin'));
        $this->putJson("/api/super-admin/lines/{$line->id}/responsible", ['user_id' => $this->user('user')->id])->assertStatus(422);
        $this->putJson("/api/super-admin/lines/{$line->id}/responsible", ['user_id' => $staff->id])
            ->assertOk()->assertJsonPath('data.responsible.id', $staff->id);
        $this->putJson("/api/super-admin/lines/{$line->id}/responsible", ['user_id' => null])->assertOk();
        $this->assertNull($line->fresh()->responsible_user_id);
    }

    public function test_responsible_info_is_visible_to_staff_only_and_revoke_frees_lines(): void
    {
        $this->lines(1);
        $line = Line::first();
        $staff = $this->user('admin', 'Ayşe Personel');
        $line->responsible_user_id = $staff->id;
        $line->save();
        $owner = $this->user();
        Complaint::create([
            'user_id' => $owner->id, 'title' => 'Gecikme', 'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs geç geldi.', 'status' => 'Beklemede', 'line_id' => $line->id,
        ]);

        // Herkese açık uçlarda sorumlu bilgisi sızmaz.
        $this->assertStringNotContainsString('responsible', json_encode($this->getJson('/api/lines')->json()));
        $this->assertStringNotContainsString('responsible', json_encode($this->getJson('/api/complaints')->json()));

        Sanctum::actingAs($staff);
        $this->getJson('/api/admin/complaints')->assertOk()
            ->assertJsonPath('data.0.responsible_name', 'Ayşe Personel')
            ->assertJsonPath('data.0.responsible_id', $staff->id);
        $this->getJson('/api/admin/lines')->assertOk()->assertJsonPath('data.0.responsible.name', 'Ayşe Personel');

        // Yetkisi kaldırılan personelin hatları sahipsiz kalır.
        Sanctum::actingAs($this->user('super_admin'));
        $this->patchJson("/api/super-admin/admins/{$staff->id}/revoke")->assertOk();
        $this->assertNull($line->fresh()->responsible_user_id);
    }

    public function test_staff_inbox_shows_own_and_unassigned_lines_but_manager_sees_all(): void
    {
        $this->lines(3);
        [$l1, $l2, $l3] = Line::orderBy('code')->get()->all();
        $ayse = $this->user('admin');
        $mehmet = $this->user('admin');
        $l1->responsible_user_id = $ayse->id; $l1->save();
        $l2->responsible_user_id = $mehmet->id; $l2->save();
        // $l3 sahipsiz

        $owner = $this->user();
        foreach ([$l1, $l2, $l3] as $line) {
            $complaint = Complaint::create([
                'user_id' => $owner->id, 'title' => 'Şikayet ' . $line->code, 'category' => 'Diğer',
                'description' => 'Açıklama metni burada.', 'status' => 'Beklemede', 'line_id' => $line->id,
            ]);
            ComplaintMessage::create([
                'complaint_id' => $complaint->id, 'sender_id' => $owner->id, 'sender_role' => 'user', 'body' => 'Merhaba',
            ]);
        }

        Sanctum::actingAs($ayse);
        $titles = collect($this->getJson('/api/messages/conversations')->assertOk()->json('data'))->pluck('title')->sort()->values()->all();
        $this->assertSame(['Şikayet BRT01', 'Şikayet BRT03'], $titles);
        $this->assertCount(2, $this->getJson('/api/messages/unread')->json('data'));

        Sanctum::actingAs($this->user('super_admin'));
        $this->getJson('/api/messages/conversations')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_new_complaint_and_user_message_push_only_to_the_line_responsible(): void
    {
        $this->lines(1);
        $line = Line::first();
        $ayse = $this->user('admin');
        $mehmet = $this->user('admin');
        $line->responsible_user_id = $ayse->id;
        $line->save();

        $project = 'resp-test';
        $path = 'fake-credentials-not-read';
        config(['services.firebase.project_id' => $project, 'services.firebase.credentials' => $path]);
        Cache::put('fcm-oauth:' . hash('sha256', $project . ':' . $path), 'fake-oauth-token', 100);
        foreach ([[$ayse->id, 'ayse-device'], [$mehmet->id, 'mehmet-device']] as [$uid, $token]) {
            DB::table('push_devices')->insert([
                'user_id' => $uid, 'token' => $token, 'token_hash' => hash('sha256', $token),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'])]);

        Sanctum::actingAs($this->user());
        $this->postJson('/api/complaints', [
            'title' => 'Otobüs geç geldi', 'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan yirmi dakika geç geldi.', 'line_id' => $line->id,
        ])->assertStatus(201);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) =>
            $request['message']['token'] === 'ayse-device' &&
            $request['message']['notification']['title'] === 'Hattınıza yeni şikayet'
        );
    }
}
