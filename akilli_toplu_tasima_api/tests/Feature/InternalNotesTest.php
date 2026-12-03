<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintNote;
use App\Models\Line;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class InternalNotesTest extends TestCase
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

    private function complaint(?User $owner): Complaint
    {
        return Complaint::create([
            'user_id' => $owner?->id, 'title' => 'Otobüs gecikti', 'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan geç geldi.', 'status' => 'Beklemede',
        ]);
    }

    public function test_staff_can_write_and_read_notes_with_author_names(): void
    {
        $complaint = $this->complaint($this->user());
        $ayse = $this->user('admin', 'Ayşe Personel');
        $mehmet = $this->user('admin', 'Mehmet Personel');

        Sanctum::actingAs($ayse);
        $this->postJson("/api/complaints/{$complaint->id}/notes", ['body' => 'Hat sorumlusuyla konuştum, perşembe dönecek.'])
            ->assertStatus(201)
            ->assertJsonPath('data.author_name', 'Ayşe Personel')
            ->assertJsonPath('data.is_mine', true);

        // Başka bir personel notu görür ve devam eder.
        Sanctum::actingAs($mehmet);
        $this->getJson("/api/complaints/{$complaint->id}/notes")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.author_name', 'Ayşe Personel')
            ->assertJsonPath('data.0.is_mine', false);
        $this->postJson("/api/complaints/{$complaint->id}/notes", ['body' => 'Perşembe tekrar bakacağım.'])->assertStatus(201);
        $this->postJson("/api/complaints/{$complaint->id}/notes", ['body' => '   '])->assertStatus(422);
    }

    public function test_users_guests_and_anonymous_cannot_access_notes(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        ComplaintNote::create(['complaint_id' => $complaint->id, 'author_id' => $this->user('admin')->id, 'body' => 'Gizli not.']);

        $this->getJson("/api/complaints/{$complaint->id}/notes")->assertStatus(401);
        $this->postJson("/api/complaints/{$complaint->id}/notes", ['body' => 'x'])->assertStatus(401);

        // Şikayetin kendi sahibi bile göremez ve yazamaz.
        Sanctum::actingAs($owner);
        $this->getJson("/api/complaints/{$complaint->id}/notes")->assertStatus(403);
        $this->postJson("/api/complaints/{$complaint->id}/notes", ['body' => 'Merhaba'])->assertStatus(403);
        $this->assertSame(1, ComplaintNote::count());
    }

    public function test_notes_never_appear_in_user_facing_or_public_responses(): void
    {
        $owner = $this->user();
        $complaint = $this->complaint($owner);
        ComplaintNote::create(['complaint_id' => $complaint->id, 'author_id' => $this->user('admin')->id, 'body' => 'ÖZEL-DAHILI-NOT']);

        $public = [
            json_encode($this->getJson('/api/complaints')->json(), JSON_UNESCAPED_UNICODE),
            json_encode($this->getJson("/api/complaints/{$complaint->id}")->json(), JSON_UNESCAPED_UNICODE),
            json_encode($this->getJson("/api/complaints/{$complaint->id}/timeline")->json(), JSON_UNESCAPED_UNICODE),
        ];
        Sanctum::actingAs($owner);
        $public[] = json_encode($this->getJson('/api/my-complaints')->json(), JSON_UNESCAPED_UNICODE);
        $public[] = json_encode($this->getJson("/api/complaints/{$complaint->id}/messages")->json(), JSON_UNESCAPED_UNICODE);

        foreach ($public as $body) {
            $this->assertStringNotContainsString('ÖZEL-DAHILI-NOT', $body);
        }
    }

    public function test_delete_is_limited_to_the_author_and_the_manager(): void
    {
        $complaint = $this->complaint($this->user());
        $ayse = $this->user('admin');
        $mehmet = $this->user('admin');
        $mine = ComplaintNote::create(['complaint_id' => $complaint->id, 'author_id' => $ayse->id, 'body' => 'Ayşe notu']);

        Sanctum::actingAs($mehmet);
        $this->deleteJson("/api/notes/{$mine->id}")->assertStatus(403);

        Sanctum::actingAs($ayse);
        $this->deleteJson("/api/notes/{$mine->id}")->assertOk();

        $other = ComplaintNote::create(['complaint_id' => $complaint->id, 'author_id' => $ayse->id, 'body' => 'Başka not']);
        Sanctum::actingAs($this->user('super_admin'));
        $this->deleteJson("/api/notes/{$other->id}")->assertOk();
        $this->assertSame(0, ComplaintNote::count());
    }

    public function test_deleted_author_shows_as_deleted_staff(): void
    {
        $complaint = $this->complaint($this->user());
        $author = $this->user('admin');
        ComplaintNote::create(['complaint_id' => $complaint->id, 'author_id' => $author->id, 'body' => 'Eski not']);
        $author->delete();

        Sanctum::actingAs($this->user('admin'));
        $this->getJson("/api/complaints/{$complaint->id}/notes")
            ->assertOk()->assertJsonPath('data.0.author_name', 'Silinmiş personel');
    }
}
