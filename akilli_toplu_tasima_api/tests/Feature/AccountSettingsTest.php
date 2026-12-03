<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use UsesIsolatedSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createIsolatedSchema();
    }

    protected function tearDown(): void
    {
        try {
            $this->dropIsolatedSchema();
        } finally {
            parent::tearDown();
        }
    }

    private function manager(): User
    {
        $user = User::factory()->create();
        $user->role = 'super_admin';
        $user->save();
        return $user;
    }

    private function change(string $current, string $new, ?string $again = null)
    {
        return $this->postJson('/api/change-password', [
            'current_password' => $current,
            'password' => $new,
            'password_confirmation' => $again ?? $new,
        ]);
    }

    public function test_account_info_is_returned_without_secrets(): void
    {
        $user = $this->manager();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/me')->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('user.role', 'super_admin');
        $this->assertArrayNotHasKey('password', $response->json('user'));
    }

    public function test_name_can_be_updated_but_role_cannot_be_changed_here(): void
    {
        $user = $this->manager();
        Sanctum::actingAs($user);

        $this->patchJson('/api/profile', ['name' => 'Yeni Ad Soyad', 'role' => 'user'])
            ->assertOk()->assertJsonPath('user.name', 'Yeni Ad Soyad');
        $this->assertSame('super_admin', $user->fresh()->role);
        $this->patchJson('/api/profile', ['name' => 'a'])->assertStatus(422);
    }

    public function test_password_change_requires_the_current_password_and_matching_confirmation(): void
    {
        $user = $this->manager();
        Sanctum::actingAs($user);

        $this->change('yanlis-sifre', 'YeniSifre123')->assertStatus(422);
        $this->change('password', 'YeniSifre123', 'baska-bir-sey')->assertStatus(422);
        $this->change('password', 'abc')->assertStatus(422);
        $this->change('password', 'password')->assertStatus(422);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->change('password', 'YeniSifre123')->assertOk();
        $this->assertTrue(Hash::check('YeniSifre123', $user->fresh()->password));
    }

    public function test_password_change_is_rate_limited(): void
    {
        Sanctum::actingAs($this->manager());

        $last = null;
        for ($i = 0; $i < 12; $i++) {
            $last = $this->change('yanlis', 'YeniSifre123');
        }
        $last->assertStatus(429);
    }
}
