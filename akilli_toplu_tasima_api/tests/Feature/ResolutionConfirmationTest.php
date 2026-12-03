<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintNotification;
use App\Models\Line;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class ResolutionConfirmationTest extends TestCase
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

    private function complaint(?User $owner): Complaint
    {
        return Complaint::create([
            'user_id' => $owner?->id, 'title' => 'Otobüs gecikti', 'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan geç geldi.', 'status' => 'Beklemede',
        ]);
    }

    private function resolve(Complaint $complaint, string $note = 'Hat sorumlusu uyarıldı.'): void
    {
        Sanctum::actingAs($this->user('admin'));
        $this->patchJson("/api/complaints/{$complaint->id}/status", ['status' => 'Çözüldü', 'resolution_note' => $note])->assertOk();
    }

    public function test_resolving_requires_a_note_and_sets_pending_confirmation(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);

        Sanctum::actingAs($this->user('admin'));
        $url = "/api/complaints/{$complaint->id}/status";
        $this->patchJson($url, ['status' => 'Çözüldü'])->assertStatus(422)->assertJsonValidationErrors('resolution_note');
        $this->patchJson($url, ['status' => 'Çözüldü', 'resolution_note' => 'abc'])->assertStatus(422);
        // Diğer durumlar not istemez.
        $this->patchJson($url, ['status' => 'İnceleniyor'])->assertOk();

        $this->patchJson($url, ['status' => 'Çözüldü', 'resolution_note' => 'Sefer saatleri düzeltildi.'])->assertOk();
        $fresh = $complaint->fresh();
        $this->assertSame('pending', $fresh->resolution_state);
        $this->assertSame('Sefer saatleri düzeltildi.', $fresh->resolution_note);

        // Sahibine "çözüm bildirildi" bildirimi gider ve not içinde yer alır.
        $notification = ComplaintNotification::where('user_id', $owner->id)->latest('id')->first();
        $this->assertSame('Şikayetiniz için çözüm bildirildi', $notification->title);
        $this->assertStringContainsString('Sefer saatleri düzeltildi.', $notification->message);

        // Onay beklerken hâlâ herkese açık listede; çözüm notu ve geçmiş notu görünür.
        $this->assertCount(1, $this->getJson('/api/complaints')->json('data'));
        $timeline = $this->getJson("/api/complaints/{$complaint->id}/timeline")->json('data');
        $this->assertSame('Sefer saatleri düzeltildi.', end($timeline)['note']);
    }

    public function test_owner_confirms_and_complaint_leaves_public_lists(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        $this->resolve($complaint);

        Sanctum::actingAs($owner);
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])
            ->assertOk()->assertJsonPath('data.resolution_state', 'confirmed');

        $this->assertCount(0, $this->getJson('/api/complaints')->json('data'));
        $this->getJson('/api/my-complaints')->assertOk()->assertJsonCount(1, 'data');
        // Bir daha yanıtlanamaz.
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])->assertStatus(422);
    }

    public function test_owner_rejecting_reopens_the_complaint_and_the_comment_is_staff_only(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        $this->resolve($complaint);

        Sanctum::actingAs($owner);
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'no', 'comment' => 'Hâlâ geç geliyor.'])->assertOk();
        $fresh = $complaint->fresh();
        $this->assertSame('İnceleniyor', $fresh->status);
        $this->assertNull($fresh->resolution_state);
        $this->assertNull($fresh->resolution_note);

        // Kullanıcının açıklaması başka üyenin gördüğü geçmişte yoktur, personele görünür.
        Sanctum::actingAs($this->user());
        $public = json_encode($this->getJson("/api/complaints/{$complaint->id}/timeline")->assertOk()->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Hâlâ geç geliyor.', $public);

        Sanctum::actingAs($this->user('admin'));
        $staff = json_encode($this->getJson("/api/complaints/{$complaint->id}/timeline")->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Hâlâ geç geliyor.', $staff);
    }

    public function test_only_the_owner_can_answer(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        $this->resolve($complaint);

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])->assertStatus(401);
        Sanctum::actingAs($this->user());
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])->assertStatus(403);
        // Personel de kullanıcı adına onaylayamaz.
        Sanctum::actingAs($this->user('admin'));
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])->assertStatus(403);
    }

    public function test_unanswered_confirmations_close_automatically_after_seven_days(): void
    {
        $owner = $this->user();
        $old = $this->complaint($owner);
        $recent = $this->complaint($owner);
        $this->resolve($old);
        $this->resolve($recent);
        $old->forceFill(['resolved_at' => now()->subDays(8)])->save();

        $this->artisan('complaints:auto-close-resolved')->assertExitCode(0);

        $this->assertSame('auto_closed', $old->fresh()->resolution_state);
        $this->assertSame('pending', $recent->fresh()->resolution_state);
        $this->assertSame(1, \App\Models\ComplaintEvent::where('type', 'resolution_auto_closed')->count());
    }

    public function test_staff_reopening_clears_resolution_info(): void
    {
        $complaint = $this->complaint($this->user());
        $this->resolve($complaint);

        $this->patchJson("/api/complaints/{$complaint->id}/status", ['status' => 'İnceleniyor'])->assertOk();

        $fresh = $complaint->fresh();
        $this->assertNull($fresh->resolution_state);
        $this->assertNull($fresh->resolution_note);
        $this->assertNull($fresh->resolved_at);
    }
}
