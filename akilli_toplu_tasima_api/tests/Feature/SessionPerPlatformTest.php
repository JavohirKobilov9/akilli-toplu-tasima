<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class SessionPerPlatformTest extends TestCase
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

    private function staff(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();
        return $user;
    }

    private function login(User $user, ?string $client = null): string
    {
        $body = ['identifier' => $user->email, 'password' => 'password'];
        if ($client !== null) {
            $body['client'] = $client;
        }

        return $this->postJson('/api/login', $body)->assertOk()->json('token');
    }

    private function statusWith(string $token): int
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/admin/complaints')->getStatusCode();
    }

    public function test_staff_can_stay_logged_in_on_web_and_mobile_at_the_same_time(): void
    {
        $user = $this->staff();

        // Mobil uygulama "client" göndermez; web paneli "web" gönderir.
        $mobile = $this->login($user);
        $web = $this->login($user, 'web');

        $this->assertSame(200, $this->statusWith($mobile));
        $this->assertSame(200, $this->statusWith($web));
    }

    public function test_new_login_replaces_only_the_session_on_the_same_platform(): void
    {
        $user = $this->staff('super_admin');
        $mobile1 = $this->login($user);
        $web1 = $this->login($user, 'web');

        $mobile2 = $this->login($user, 'mobile');
        $this->assertSame(401, $this->statusWith($mobile1));
        $this->assertSame(200, $this->statusWith($web1));
        $this->assertSame(200, $this->statusWith($mobile2));

        $web2 = $this->login($user, 'web');
        $this->assertSame(401, $this->statusWith($web1));
        $this->assertSame(200, $this->statusWith($mobile2));
        $this->assertSame(200, $this->statusWith($web2));

        // Hesap başına en fazla bir web + bir mobil oturum.
        $this->assertSame(2, $user->tokens()->count());
    }

    public function test_web_logout_keeps_the_phone_session_and_its_push_registration(): void
    {
        $user = $this->staff();
        $mobile = $this->login($user);
        $this->app['auth']->forgetGuards();
        $this->withToken($mobile)->postJson('/api/push-devices', ['token' => 'telefon-cihazi'])->assertSuccessful();

        $web = $this->login($user, 'web');
        $this->app['auth']->forgetGuards();
        $this->withToken($web)->postJson('/api/logout')->assertOk();

        $this->assertSame(401, $this->statusWith($web));
        $this->assertSame(200, $this->statusWith($mobile));
        $this->assertSame(1, DB::table('push_devices')->where('user_id', $user->id)->count());
    }

    public function test_invalid_client_value_is_rejected(): void
    {
        $user = $this->staff();

        $this->postJson('/api/login', ['identifier' => $user->email, 'password' => 'password', 'client' => 'tablet'])
            ->assertStatus(422);
    }

    public function test_revoking_staff_rights_closes_both_sessions(): void
    {
        $staff = $this->staff();
        $mobile = $this->login($staff);
        $web = $this->login($staff, 'web');

        $manager = $this->staff('super_admin');
        $this->app['auth']->forgetGuards();
        $this->withToken($this->login($manager, 'web'))
            ->patchJson("/api/super-admin/admins/{$staff->id}/revoke")->assertOk();

        $this->assertSame(401, $this->statusWith($mobile));
        $this->assertSame(401, $this->statusWith($web));
    }
}
