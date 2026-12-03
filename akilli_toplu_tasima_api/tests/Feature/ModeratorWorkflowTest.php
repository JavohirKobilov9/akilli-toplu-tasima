<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintEvent;
use App\Models\ComplaintNotification;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class ModeratorWorkflowTest extends TestCase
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

    private function user(string $role = 'user', ?string $name = null): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        if ($name !== null) {
            $user->name = $name;
        }
        $user->save();
        return $user;
    }

    private function complaint(?User $owner = null): Complaint
    {
        return Complaint::create([
            'user_id' => ($owner ?? $this->user())->id, 'title' => 'Otobüs gecikti', 'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan geç geldi.', 'status' => 'Beklemede',
        ]);
    }

    private function status(Complaint $c, array $body)
    {
        return $this->patchJson("/api/complaints/{$c->id}/status", $body);
    }

    private function reply(Complaint $c, string $text)
    {
        return $this->patchJson("/api/complaints/{$c->id}/reply", ['moderator_reply' => $text]);
    }

    public function test_first_acting_moderator_is_assigned_and_stays(): void
    {
        $complaint = $this->complaint();
        $ayse = $this->user('admin', 'Ayşe');
        $mehmet = $this->user('admin', 'Mehmet');

        Sanctum::actingAs($ayse);
        $this->status($complaint, ['status' => 'İnceleniyor'])->assertOk();
        $this->assertSame($ayse->id, $complaint->fresh()->moderator_id);

        Sanctum::actingAs($mehmet);
        $this->reply($complaint, 'Konu ilgili birime iletildi.')->assertOk();
        $this->assertSame($ayse->id, $complaint->fresh()->moderator_id);

        // Atanan moderatör pasife alınırsa sonraki işlemi yapan devralır.
        $ayse->forceFill(['disabled_at' => now()])->save();
        $this->reply($complaint, 'Güncelleme: sefer saatleri inceleniyor.')->assertOk();
        $this->assertSame($mehmet->id, $complaint->fresh()->moderator_id);

        $this->getJson('/api/admin/complaints')
            ->assertJsonPath('data.0.moderator_name', 'Mehmet')
            ->assertJsonPath('data.0.moderator_reply', 'Güncelleme: sefer saatleri inceleniyor.');
    }

    public function test_reply_notifies_owner_once_and_is_visible_without_moderator_identity(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        Sanctum::actingAs($this->user('admin', 'Gizli Moderatör'));

        $this->reply($complaint, 'Talebiniz inceleniyor.')->assertOk();
        $this->reply($complaint, 'Talebiniz inceleniyor.')->assertOk(); // aynı metin: tekrar bildirim yok
        $this->assertSame(1, ComplaintNotification::where('user_id', $owner->id)->count());
        $this->assertSame(1, ComplaintEvent::where('type', 'moderator_reply')->count());
        $this->assertSame('Beklemede', $complaint->fresh()->status);

        Sanctum::actingAs($owner);
        $mine = $this->getJson('/api/my-complaints')->assertOk();
        $mine->assertJsonPath('data.0.moderator_reply', 'Talebiniz inceleniyor.');

        Sanctum::actingAs($this->user());
        foreach (['/api/complaints', "/api/complaints/{$complaint->id}", "/api/complaints/{$complaint->id}/timeline"] as $url) {
            $json = json_encode($this->getJson($url)->assertOk()->json(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('moderator_id', $json, $url);
            $this->assertStringNotContainsString('Gizli Moderatör', $json, $url);
        }
    }

    public function test_only_staff_can_reply_and_reply_is_validated(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);

        $this->reply($complaint, 'Yanıt metni')->assertStatus(401);
        Sanctum::actingAs($owner);
        $this->reply($complaint, 'Yanıt metni')->assertStatus(403);
        Sanctum::actingAs($this->user('admin'));
        $this->reply($complaint, 'abc')->assertStatus(422);
        $this->reply($complaint, str_repeat('a', 1001))->assertStatus(422);
        $this->assertNull($complaint->fresh()->moderator_reply);
    }

    public function test_rejecting_requires_a_reason_and_hides_the_complaint_from_public_list(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        Sanctum::actingAs($this->user('admin'));

        $this->status($complaint, ['status' => 'Reddedildi'])->assertStatus(422)->assertJsonValidationErrors('moderator_reply');
        $this->status($complaint, ['status' => 'Reddedildi', 'moderator_reply' => 'Aynı konuda mükerrer kayıt.'])->assertOk();

        $notification = ComplaintNotification::where('user_id', $owner->id)->latest('id')->first();
        $this->assertSame('Şikayetiniz reddedildi', $notification->title);
        $this->assertStringContainsString('mükerrer kayıt', $notification->message);
        $this->assertCount(0, $this->getJson('/api/complaints')->json('data'));
        $this->getJson('/api/admin/complaints')->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'Reddedildi');

        Sanctum::actingAs($owner);
        $this->getJson('/api/my-complaints')->assertJsonPath('data.0.status', 'Reddedildi')
            ->assertJsonPath('data.0.moderator_reply', 'Aynı konuda mükerrer kayıt.');
        // Reddedilen şikayette çözüm onayı yoktur.
        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])->assertStatus(422);
    }

    public function test_reopening_a_rejected_complaint_clears_the_rejection_reason(): void
    {
        $complaint = $this->complaint();
        Sanctum::actingAs($this->user('super_admin'));
        $this->status($complaint, ['status' => 'Reddedildi', 'moderator_reply' => 'Yanlışlıkla reddedildi.'])->assertOk();

        $this->status($complaint, ['status' => 'İnceleniyor'])->assertOk();

        $this->assertNull($complaint->fresh()->moderator_reply);
    }

    public function test_reply_can_serve_as_resolution_note(): void
    {
        $complaint = $this->complaint();
        Sanctum::actingAs($this->user('admin'));

        $this->status($complaint, ['status' => 'Çözüldü', 'moderator_reply' => 'Sefer saatleri düzeltildi.'])->assertOk();

        $fresh = $complaint->fresh();
        $this->assertSame('Sefer saatleri düzeltildi.', $fresh->resolution_note);
        $this->assertSame('Sefer saatleri düzeltildi.', $fresh->moderator_reply);
        $this->assertSame('pending', $fresh->resolution_state);
    }

    public function test_reply_sent_with_unchanged_status_is_not_lost(): void
    {
        $complaint = $this->complaint();
        Sanctum::actingAs($this->user('admin'));

        $this->status($complaint, ['status' => 'Beklemede', 'moderator_reply' => 'Kaydınız sıraya alındı.'])->assertOk();

        $this->assertSame('Kaydınız sıraya alındı.', $complaint->fresh()->moderator_reply);
    }

    public function test_updated_at_changes_when_the_complaint_is_updated(): void
    {
        $complaint = $this->complaint();
        Complaint::whereKey($complaint->id)->toBase()->update(['updated_at' => now()->subDays(2)]);
        $before = $complaint->fresh()->updated_at;
        Sanctum::actingAs($this->user('admin'));

        $this->reply($complaint, 'Güncel bilgi paylaşıldı.')->assertOk();

        $this->assertTrue($complaint->fresh()->updated_at->gt($before));
    }
}
