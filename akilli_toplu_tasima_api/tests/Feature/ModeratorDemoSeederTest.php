<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Line;
use App\Models\User;
use App\Support\ModeratorPerformance;
use Database\Seeders\ModeratorDemoSeeder;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Örnek veri üreticisi tutarlı kayıt üretmeli, panelleri bozmamalı ve iz bırakmadan silinebilmeli.
class ModeratorDemoSeederTest extends TestCase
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

    public function test_demo_data_is_consistent_and_fully_removable(): void
    {
        $moderator = User::factory()->create();
        $moderator->forceFill(['role' => 'admin'])->save();
        Line::create(['code' => 'BRT94', 'name' => 'Test', 'transport_type' => 'Otobüs', 'is_active' => true]);

        $this->seed(ModeratorDemoSeeder::class);

        $this->assertDatabaseCount('users', 25);
        $this->assertDatabaseCount('complaints', 56);
        // Puanlar yalnızca karşılıklı mesajlaşılan şikayetlerde ve 1-5 arasındadır.
        $ratings = \App\Models\ModeratorRating::all();
        $this->assertGreaterThan(10, $ratings->count());
        foreach ($ratings as $rating) {
            $this->assertTrue($rating->score >= 1 && $rating->score <= 5);
            $this->assertTrue(\App\Models\ComplaintMessage::where('complaint_id', $rating->complaint_id)->where('sender_role', 'user')->exists());
            $this->assertTrue(\App\Models\ComplaintMessage::where('complaint_id', $rating->complaint_id)->where('sender_role', 'staff')->exists());
        }
        // Gelecek tarihli kayıt ve gönderilmiş bildirim yoktur.
        foreach (['complaints', 'complaint_messages', 'complaint_events', 'complaint_notes', 'moderator_ratings'] as $table) {
            $this->assertSame(0, \DB::table($table)->where('created_at', '>', now())->count(), $table);
        }
        $this->assertDatabaseCount('complaint_notifications', 0);

        // Tekrar çalıştırmak çoğaltmaz.
        $this->seed(ModeratorDemoSeeder::class);
        $this->assertDatabaseCount('complaints', 56);

        $summary = ModeratorPerformance::summary($moderator->id);
        $this->assertSame(20, $summary['confirmed_resolutions']);
        $this->assertSame($ratings->count(), $summary['rating_count']);
        // Çözüm akışındaki her kayıt "Çözüldü" durumundadır.
        $this->assertSame(25, Complaint::whereIn('resolution_state', ['pending', 'confirmed'])->where('status', 'Çözüldü')->count());

        Sanctum::actingAs($moderator);
        $this->getJson('/api/admin/complaints')->assertOk()->assertJsonCount(56, 'data');
        $this->assertCount(6, $this->getJson('/api/messages/unread')->assertOk()->json('data'));

        ModeratorDemoSeeder::remove();
        $this->assertDatabaseCount('users', 1);
        foreach (['complaints', 'complaint_messages', 'complaint_events', 'complaint_notes', 'moderator_ratings', 'complaint_comments', 'comment_reactions'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
