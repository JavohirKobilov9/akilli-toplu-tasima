<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintNotification;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class MessagingTest extends TestCase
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
            'user_id' => $owner?->id,
            'title' => 'Otobüs gecikti',
            'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan geç geldi.',
            'status' => 'Beklemede',
        ]);
    }

    public function test_owner_and_staff_can_chat_and_read_receipts_work(): void
    {
        $owner = $this->user();
        $staff = $this->user('admin');
        $complaint = $this->complaint($owner);

        Sanctum::actingAs($owner);
        $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => 'Merhaba, ne zaman çözülür?'])
            ->assertStatus(201)
            ->assertJsonPath('data.sender_role', 'user')
            ->assertJsonPath('data.is_mine', true);

        // Personelin okunmamış mesajı var.
        Sanctum::actingAs($staff);
        $this->getJson('/api/messages/unread')->assertOk()->assertJsonPath('data.0.count', 1);

        $this->getJson("/api/complaints/{$complaint->id}/messages")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_mine', false);

        // Okununca sayaç sıfırlanır.
        $this->getJson('/api/messages/unread')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => 'İnceliyoruz, teşekkürler.'])
            ->assertStatus(201)
            ->assertJsonPath('data.sender_role', 'staff');

        // Sahibine bildirim kaydı oluşur ve okunmamış mesaj görünür.
        $this->assertSame(1, ComplaintNotification::where('user_id', $owner->id)->where('title', 'Belediyeden yeni mesaj')->count());
        Sanctum::actingAs($owner);
        $this->getJson('/api/messages/unread')->assertOk()->assertJsonPath('data.0.count', 1);
    }

    public function test_conversation_inbox_lists_threads_with_unread_counts(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $staff = $this->user('admin');
        $mine = $this->complaint($owner);
        $theirs = $this->complaint($other);

        Sanctum::actingAs($staff);
        $this->postJson("/api/complaints/{$mine->id}/messages", ['body' => 'Sizi arıyoruz.'])->assertStatus(201);
        Sanctum::actingAs($other);
        $this->postJson("/api/complaints/{$theirs->id}/messages", ['body' => 'Merhaba'])->assertStatus(201);

        // Kullanıcı yalnızca kendi konuşmasını görür; personelin yazdığı mesaj okunmamıştır.
        Sanctum::actingAs($owner);
        $this->getJson('/api/messages/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.complaint_id', $mine->id)
            ->assertJsonPath('data.0.unread', 1)
            ->assertJsonPath('data.0.last_body', 'Sizi arıyoruz.');

        // Personel tüm konuşmaları görür; kullanıcıdan gelen okunmamıştır.
        Sanctum::actingAs($staff);
        $this->getJson('/api/messages/conversations')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.complaint_id', $theirs->id)
            ->assertJsonPath('data.0.unread', 1);
    }

    public function test_chat_includes_complaint_summary_without_private_staff_data(): void
    {
        $owner = $this->user();
        $moderator = $this->user('admin');
        $moderator->name = 'Gizli Moderatör';
        $moderator->save();
        $line = \App\Models\Line::create(['code' => 'BRT94', 'name' => 'Özet Hattı', 'transport_type' => 'Otobüs', 'is_active' => true]);
        $complaint = $this->complaint($owner);
        $complaint->forceFill([
            'line_id' => $line->id, 'moderator_id' => $moderator->id, 'moderator_reply' => 'İnceliyoruz.',
        ])->save();
        \App\Models\ComplaintNote::create(['complaint_id' => $complaint->id, 'author_id' => $moderator->id, 'body' => 'GIZLI-NOT']);

        Sanctum::actingAs($owner);
        $response = $this->getJson("/api/complaints/{$complaint->id}/messages")
            ->assertOk()
            ->assertJsonPath('complaint.line_code', 'BRT94')
            ->assertJsonPath('complaint.line_name', 'Özet Hattı')
            ->assertJsonPath('complaint.title', 'Otobüs gecikti')
            ->assertJsonPath('complaint.status', 'Beklemede')
            ->assertJsonPath('complaint.moderator_reply', 'İnceliyoruz.');

        $json = json_encode($response->json(), JSON_UNESCAPED_UNICODE);
        foreach (['GIZLI-NOT', 'Gizli Moderatör', 'moderator_id', 'guest_token', $owner->email] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }

        // Durum değişince bir sonraki yenilemede özet de güncel gelir.
        $complaint->forceFill(['status' => 'İnceleniyor'])->save();
        $this->getJson("/api/complaints/{$complaint->id}/messages?after_id=999999")
            ->assertJsonPath('complaint.status', 'İnceleniyor');
    }

    public function test_after_id_returns_only_newer_messages(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        Sanctum::actingAs($owner);

        $first = $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => 'Bir'])->json('data.id');
        $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => 'İki']);

        $this->getJson("/api/complaints/{$complaint->id}/messages?after_id={$first}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'İki');
    }

    public function test_strangers_and_guest_complaints_are_blocked(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        $guestComplaint = $this->complaint(null);

        $this->getJson("/api/complaints/{$complaint->id}/messages")->assertStatus(401);

        Sanctum::actingAs($this->user());
        $this->getJson("/api/complaints/{$complaint->id}/messages")->assertStatus(403);
        $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => 'selam'])->assertStatus(403);

        Sanctum::actingAs($this->user('admin'));
        $this->getJson("/api/complaints/{$guestComplaint->id}/messages")->assertStatus(422);
    }

    public function test_profanity_is_blocked_for_users_and_empty_messages_are_rejected(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        Sanctum::actingAs($owner);

        $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => 'amk personel'])->assertStatus(422);
        $this->postJson("/api/complaints/{$complaint->id}/messages", ['body' => '   '])->assertStatus(422);
        $this->assertDatabaseCount('complaint_messages', 0);
    }
}
