<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintMessage;
use App\Models\ModeratorRating;
use App\Models\User;
use App\Support\ModeratorPerformance;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class ModeratorRatingTest extends TestCase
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

    private function complaint(User $owner, array $override = []): Complaint
    {
        $complaint = new Complaint();
        $complaint->forceFill(array_merge([
            'user_id' => $owner->id, 'title' => 'Otobüs gecikti', 'category' => 'Sefer Gecikmesi',
            'description' => 'Otobüs duraktan geç geldi.', 'status' => 'İnceleniyor',
        ], $override))->save();
        return $complaint;
    }

    private function message(Complaint $complaint, User $sender, $at = null): void
    {
        $message = new ComplaintMessage();
        $message->forceFill([
            'complaint_id' => $complaint->id, 'sender_id' => $sender->id,
            'sender_role' => $sender->isAdmin() ? 'staff' : 'user', 'body' => 'Merhaba',
            'created_at' => $at ?? now(), 'updated_at' => $at ?? now(),
        ])->save();
    }

    private function badge(int $moderatorId, string $key): array
    {
        return collect(ModeratorPerformance::summary($moderatorId)['badges'])->firstWhere('key', $key);
    }

    private function resolved(User $owner, User $moderator, string $state = 'confirmed', array $override = []): Complaint
    {
        return $this->complaint($owner, array_merge([
            'status' => 'Çözüldü', 'resolution_state' => $state, 'resolved_at' => now(), 'resolved_by' => $moderator->id,
        ], $override));
    }

    public function test_rating_opens_only_after_the_resolution_closes(): void
    {
        $owner = $this->user();
        $moderator = $this->user('admin');
        $complaint = $this->complaint($owner);
        $url = "/api/complaints/{$complaint->id}/rating";
        Sanctum::actingAs($owner);

        // Çözülmeden (mesajlaşma olsa bile) puan verilemez.
        $this->message($complaint, $owner);
        $this->message($complaint, $moderator);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_rate', false);
        $this->postJson($url, ['score' => 5])->assertStatus(422);

        // Çözüldü dendi ama sahibi henüz onaylamadı.
        $complaint->forceFill(['status' => 'Çözüldü', 'resolution_state' => 'pending', 'resolved_at' => now(), 'resolved_by' => $moderator->id])->save();
        $this->postJson($url, ['score' => 5])->assertStatus(422);

        $this->postJson("/api/complaints/{$complaint->id}/resolution", ['answer' => 'yes'])->assertOk();
        $this->getJson($url)->assertJsonPath('data.can_rate', true)->assertJsonPath('data.moderator.name', $moderator->name);
        $this->postJson($url, ['score' => 4, 'comment' => 'Hızlı çözüldü.'])
            ->assertOk()->assertJsonPath('data.rating.score', 4);
        $this->assertDatabaseHas('moderator_ratings', ['moderator_id' => $moderator->id, 'user_id' => $owner->id]);
    }

    public function test_auto_closed_complaint_can_be_rated_without_messages_and_changed(): void
    {
        $owner = $this->user();
        $moderator = $this->user('admin');
        $complaint = $this->resolved($owner, $moderator, 'auto_closed');
        Sanctum::actingAs($owner);
        $url = "/api/complaints/{$complaint->id}/rating";

        $this->postJson($url, ['score' => 2])->assertOk();
        $this->postJson($url, ['score' => 5])->assertOk();

        $this->assertDatabaseCount('moderator_ratings', 1);
        $this->assertDatabaseHas('moderator_ratings', ['moderator_id' => $moderator->id, 'score' => 5]);
    }

    public function test_members_and_staff_see_only_the_stars_on_resolved_complaints(): void
    {
        $owner = $this->user();
        $moderator = $this->user('admin');
        $rated = $this->resolved($owner, $moderator);
        $unrated = $this->resolved($this->user(), $moderator);
        ModeratorRating::create([
            'complaint_id' => $rated->id, 'user_id' => $owner->id,
            'moderator_id' => $moderator->id, 'score' => 4, 'comment' => 'Gizli yorum',
        ]);

        Sanctum::actingAs($this->user());
        $list = $this->getJson('/api/complaints?tab=resolved')->assertOk();
        $rows = collect($list->json('data'))->keyBy('id');
        $this->assertSame(4, $rows[$rated->id]['rating_score']);
        $this->assertNull($rows[$unrated->id]['rating_score']);
        $this->assertArrayNotHasKey('rating', $rows[$rated->id]);
        $this->assertStringNotContainsString('Gizli yorum', $list->getContent());
        $detail = $this->getJson("/api/complaints/{$rated->id}")->assertJsonPath('data.rating_score', 4);
        $this->assertArrayNotHasKey('rating', $detail->json('data'));
        $this->assertStringNotContainsString('Gizli yorum', $detail->getContent());

        Sanctum::actingAs($moderator);
        $admin = $this->getJson('/api/admin/complaints')->assertOk();
        $this->assertSame(4, collect($admin->json('data'))->firstWhere('id', $rated->id)['rating_score']);
        $this->assertStringNotContainsString('Gizli yorum', $admin->getContent());
    }

    public function test_only_the_owner_can_rate_and_input_is_validated(): void
    {
        $owner = $this->user();
        $moderator = $this->user('admin');
        $complaint = $this->resolved($owner, $moderator);
        $url = "/api/complaints/{$complaint->id}/rating";

        $this->postJson($url, ['score' => 5])->assertStatus(401);
        foreach ([$this->user(), $moderator, $this->user('super_admin')] as $other) {
            Sanctum::actingAs($other);
            $this->postJson($url, ['score' => 5])->assertStatus(403);
            $this->getJson($url)->assertStatus(403);
        }

        Sanctum::actingAs($owner);
        foreach ([0, 6, 'beş'] as $bad) {
            $this->postJson($url, ['score' => $bad])->assertStatus(422);
        }
        $this->postJson($url, ['score' => 1, 'comment' => 'amk'])->assertStatus(422);
        $this->postJson($url, ['score' => 1, 'comment' => str_repeat('a', 501)])->assertStatus(422);
        $this->assertDatabaseCount('moderator_ratings', 0);
    }

    public function test_badges_follow_the_thresholds(): void
    {
        $moderator = $this->user('admin');
        $this->assertFalse($this->badge($moderator->id, 'first')['earned']);

        foreach ([5, 4, 3] as $i => $score) {
            $owner = $this->user();
            $complaint = $this->complaint($owner);
            ModeratorRating::create([
                'complaint_id' => $complaint->id, 'user_id' => $owner->id,
                'moderator_id' => $moderator->id, 'score' => $score,
            ]);
        }
        $this->assertTrue($this->badge($moderator->id, 'first')['earned']);
        $this->assertTrue($this->badge($moderator->id, 'bronze')['earned']);
        $this->assertFalse($this->badge($moderator->id, 'silver')['earned']);

        // Çözüm Ustası: 4 onaylı çözüm yetmez, 5 yeter.
        foreach (range(1, 4) as $i) {
            $this->complaint($this->user(), ['moderator_id' => $moderator->id, 'status' => 'Çözüldü', 'resolution_state' => 'confirmed']);
        }
        $this->assertFalse($this->badge($moderator->id, 'solver')['earned']);
        $this->complaint($this->user(), ['moderator_id' => $moderator->id, 'status' => 'Çözüldü', 'resolution_state' => 'confirmed']);
        $this->assertTrue($this->badge($moderator->id, 'solver')['earned']);
    }

    public function test_fast_reply_badge_uses_the_time_to_first_answer(): void
    {
        $fast = $this->user('admin');
        $slow = $this->user('admin');
        foreach ([[$fast, 2], [$slow, 60]] as [$moderator, $hours]) {
            foreach (range(1, 5) as $i) {
                $owner = $this->user();
                $complaint = $this->complaint($owner);
                $this->message($complaint, $owner, now()->subDays(10));
                $this->message($complaint, $moderator, now()->subDays(10)->addHours($hours));
            }
        }

        $this->assertTrue($this->badge($fast->id, 'fast')['earned']);
        $this->assertFalse($this->badge($slow->id, 'fast')['earned']);
        $this->assertSame(2.0, ModeratorPerformance::summary($fast->id)['average_first_reply_hours']);
    }

    public function test_performance_pages_respect_roles(): void
    {
        $moderator = $this->user('admin');

        $this->getJson('/api/moderator/performance')->assertStatus(401);
        Sanctum::actingAs($this->user());
        $this->getJson('/api/moderator/performance')->assertStatus(403);
        $this->getJson('/api/super-admin/moderator-performance')->assertStatus(403);

        Sanctum::actingAs($moderator);
        $this->getJson('/api/moderator/performance')->assertOk()->assertJsonPath('data.rating_count', 0);
        $this->getJson('/api/super-admin/moderator-performance')->assertStatus(403);

        Sanctum::actingAs($this->user('super_admin'));
        $this->getJson('/api/super-admin/moderator-performance')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $moderator->id);
    }

    public function test_moderator_sees_ratings_anonymously_but_manager_sees_details(): void
    {
        $owner = $this->user();
        $owner->forceFill(['name' => 'Gizli Vatandaş'])->save();
        $moderator = $this->user('admin');
        $complaint = $this->complaint($owner, ['title' => 'Gizli Başlık']);
        ModeratorRating::create([
            'complaint_id' => $complaint->id, 'user_id' => $owner->id,
            'moderator_id' => $moderator->id, 'score' => 2, 'comment' => 'Geç döndüler.',
        ]);

        Sanctum::actingAs($moderator);
        $mine = $this->getJson('/api/moderator/performance')->assertOk();
        $mine->assertJsonPath('data.recent.0.score', 2)->assertJsonPath('data.recent.0.comment', 'Geç döndüler.');
        $this->assertEqualsCanonicalizing(['score', 'comment', 'rated_on'], array_keys($mine->json('data.recent.0')));
        $json = $mine->getContent();
        foreach (['Gizli Vatandaş', 'Gizli Başlık', (string) $complaint->id . ','] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($mine->json('data.recent')), $secret);
        }

        Sanctum::actingAs($this->user('super_admin'));
        $this->getJson('/api/super-admin/moderator-performance')->assertOk()
            ->assertJsonPath('data.0.recent.0.user_name', 'Gizli Vatandaş')
            ->assertJsonPath('data.0.recent.0.complaint_title', 'Gizli Başlık')
            ->assertJsonPath('data.0.recent.0.complaint_id', $complaint->id);
    }
}
