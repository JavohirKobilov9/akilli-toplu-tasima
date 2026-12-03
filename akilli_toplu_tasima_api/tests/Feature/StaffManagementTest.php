<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

/**
 * RBAC: user (mobil kullanıcı), admin (moderatör), super_admin (başyönetici).
 */
class StaffManagementTest extends TestCase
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

    private function user(string $role = 'user'): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();
        return $user;
    }

    private function newStaff(string $email = 'yeni.moderator@example.com'): array
    {
        return [
            'name' => 'Yeni Moderatör',
            'email' => $email,
            'password' => 'Sifre12345',
            'password_confirmation' => 'Sifre12345',
        ];
    }

    private function login(User $user, ?string $client = null, string $password = 'password')
    {
        $this->app['auth']->forgetGuards();
        $body = ['identifier' => $user->email, 'password' => $password];
        if ($client !== null) {
            $body['client'] = $client;
        }

        return $this->postJson('/api/login', $body);
    }

    public function test_only_the_manager_can_list_and_create_moderators(): void
    {
        foreach (['user', 'admin'] as $role) {
            Sanctum::actingAs($this->user($role));
            $this->getJson('/api/super-admin/admins')->assertStatus(403);
            $this->postJson('/api/super-admin/admins', $this->newStaff())->assertStatus(403);
        }
        $this->assertSame(0, User::where('email', 'yeni.moderator@example.com')->count());

        Sanctum::actingAs($this->user('super_admin'));
        $this->postJson('/api/super-admin/admins', $this->newStaff() + ['role' => 'super_admin'])
            ->assertStatus(201)
            ->assertJsonPath('data.role', 'admin'); // rol istemciden alınmaz
        $this->getJson('/api/super-admin/admins')->assertOk()->assertJsonPath('data.0.status', 'Aktif');
    }

    public function test_moderator_cannot_edit_revoke_disable_or_promote(): void
    {
        $target = $this->user('admin');
        $regular = $this->user('user');

        Sanctum::actingAs($this->user('admin'));
        $this->patchJson("/api/super-admin/admins/{$target->id}", ['name' => 'Yeni Ad', 'email' => 'yeni@example.com'])->assertStatus(403);
        $this->patchJson("/api/super-admin/admins/{$target->id}/revoke")->assertStatus(403);
        $this->patchJson("/api/super-admin/admins/{$target->id}/disable")->assertStatus(403);
        $this->patchJson("/api/super-admin/admins/{$target->id}/enable")->assertStatus(403);
        $this->patchJson("/api/super-admin/users/{$regular->id}/promote")->assertStatus(403);
        $this->getJson('/api/super-admin/users')->assertStatus(403);
        $this->assertNull($target->fresh()->disabled_at);
    }

    public function test_web_login_is_refused_for_regular_users_without_issuing_a_token(): void
    {
        $user = $this->user('user');

        $this->login($user, 'web')->assertStatus(403)->assertJsonMissing(['token']);
        $this->assertSame(0, $user->tokens()->count());

        // Aynı kullanıcı mobilden girebilir (mobil yapı bozulmaz).
        $this->login($user)->assertOk()->assertJsonStructure(['token']);

        $this->login($this->user('admin'), 'web')->assertOk();
        $this->login($this->user('super_admin'), 'web')->assertOk();

        // Yanlış şifrede rol bilgisi sızmaz.
        $this->login($this->user('user'), 'web', 'yanlis')->assertStatus(422);
    }

    public function test_web_attempt_does_not_reactivate_a_frozen_regular_user(): void
    {
        $user = $this->user('user');
        $user->frozen_at = now()->subDay();
        $user->save();

        $this->login($user, 'web')->assertStatus(403);

        $this->assertNotNull($user->fresh()->frozen_at);
    }

    public function test_disabling_a_moderator_closes_access_and_frees_lines_but_keeps_the_account(): void
    {
        $moderator = $this->user('admin');
        $line = Line::create(['code' => 'BRT93', 'name' => 'Test', 'transport_type' => 'Otobüs', 'is_active' => true]);
        $line->responsible_user_id = $moderator->id;
        $line->save();
        $mobileToken = $this->login($moderator)->json('token');
        $webToken = $this->login($moderator, 'web')->json('token');
        DB::table('push_devices')->insert([
            'user_id' => $moderator->id, 'token' => 'cihaz', 'token_hash' => hash('sha256', 'cihaz'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $manager = $this->user('super_admin');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($manager);
        $this->patchJson("/api/super-admin/admins/{$moderator->id}/disable")
            ->assertOk()->assertJsonPath('data.status', 'Pasif');

        $this->assertNotNull(User::find($moderator->id)); // hesap silinmez
        $this->assertNull($line->fresh()->responsible_user_id);
        $this->assertSame(0, $moderator->tokens()->count());
        $this->assertSame(0, DB::table('push_devices')->where('user_id', $moderator->id)->count());

        // Pasif moderatör yeniden atanamaz.
        $this->putJson("/api/super-admin/lines/{$line->id}/responsible", ['user_id' => $moderator->id])->assertStatus(422);
        $this->getJson('/api/super-admin/admins')->assertJsonPath('data.0.status', 'Pasif');

        foreach ([$mobileToken, $webToken] as $token) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson('/api/admin/complaints')->assertStatus(401);
        }
        $this->flushHeaders();
        $this->login($moderator)->assertStatus(403);
        $this->login($moderator, 'web')->assertStatus(403);

        // Oturumu bir şekilde kalsa bile pasif hesap yönetim yetkisi taşımaz.
        Sanctum::actingAs($moderator->fresh());
        $this->getJson('/api/admin/complaints')->assertStatus(403);

        // Etkinleştirilince yeniden girebilir.
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($manager);
        $this->patchJson("/api/super-admin/admins/{$moderator->id}/enable")->assertOk()->assertJsonPath('data.status', 'Aktif');
        $this->login($moderator, 'web')->assertOk();
    }

    public function test_manager_and_regular_accounts_cannot_be_disabled_through_this_route(): void
    {
        $manager = $this->user('super_admin');
        Sanctum::actingAs($manager);

        $this->patchJson("/api/super-admin/admins/{$manager->id}/disable")->assertStatus(404);
        $this->patchJson('/api/super-admin/admins/' . $this->user('user')->id . '/disable')->assertStatus(404);
    }
}
