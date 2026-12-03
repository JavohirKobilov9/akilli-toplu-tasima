<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Line;
use App\Models\User;
use Database\Seeders\RecentActivitySeeder;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Sunum öncesi tazeleme: süre filtreleri ve "Çözülenler" boş kalmamalı, gerçek kayıtlara dokunulmamalı.
class RecentActivitySeederTest extends TestCase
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

    public function test_adds_recent_complaints_and_resolves_only_synthetic_ones(): void
    {
        $moderator = User::factory()->create();
        $moderator->forceFill(['role' => 'admin'])->save();
        $line = Line::create(['code' => 'BRT94', 'name' => 'Test', 'transport_type' => 'Otobüs', 'is_active' => true]);
        $old = now()->subDays(20);
        foreach (range(1, 10) as $i) {
            $c = new Complaint();
            $c->timestamps = false;
            $c->forceFill([
                'user_id' => null, 'guest_name' => 'Ayşe Kaya', 'is_synthetic' => true, 'title' => "eski-$i",
                'description' => 'x', 'category' => 'Diğer', 'status' => 'Beklemede', 'line_id' => $line->id,
                'created_at' => $old, 'updated_at' => $old,
            ])->save();
        }
        $real = new Complaint();
        $real->forceFill([
            'user_id' => $moderator->id, 'title' => 'gercek', 'description' => 'x', 'category' => 'Diğer',
            'status' => 'Beklemede', 'line_id' => $line->id, 'created_at' => $old,
        ])->save();

        $this->seed(RecentActivitySeeder::class);

        $this->assertDatabaseCount('complaints', 21);
        $this->assertSame('Beklemede', $real->fresh()->status);
        $solved = Complaint::where('status', 'Çözüldü')->get();
        $this->assertCount(8, $solved);
        foreach ($solved as $c) {
            $this->assertTrue($c->is_synthetic);
            $this->assertTrue($c->resolved_at->between($c->created_at, now()));
            $this->assertLessThanOrEqual(5 * 24, $c->created_at->diffInHours($c->resolved_at));
        }

        Sanctum::actingAs(User::factory()->create());
        $this->assertCount(4, $this->getJson('/api/complaints?period=day')->json('data'));
        $this->assertCount(10, $this->getJson('/api/complaints?period=week')->json('data'));
        $this->assertCount(8, $this->getJson('/api/complaints?tab=resolved&period=month')->json('data'));
        $this->assertSame(8, $this->getJson('/api/complaints?tab=resolved')->json('summary.resolved_last_30_days'));
        $this->assertLessThanOrEqual(5, $this->getJson('/api/complaints?tab=resolved')->json('summary.average_resolution_days'));
    }
}
