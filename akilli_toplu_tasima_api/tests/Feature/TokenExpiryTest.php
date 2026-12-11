<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Giriş anahtarları 30 gün sonra geçersiz olur (sonsuz yaşayan anahtar yok).
class TokenExpiryTest extends TestCase
{
    use UsesIsolatedSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createIsolatedSchema(); // gerçek proje verisine dokunulmaz
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->dropIsolatedSchema();
        parent::tearDown();
    }

    private function status(string $token): int
    {
        $this->app['auth']->forgetGuards(); // aynı testte önceki isteğin kullanıcısı hatırlanmasın

        return $this->withToken($token)->getJson('/api/notifications')->getStatusCode();
    }

    public function test_token_works_for_30_days_then_expires(): void
    {
        $this->assertSame(43200, config('sanctum.expiration'));
        $token = User::factory()->create()->createToken('test')->plainTextToken;

        $this->assertSame(200, $this->status($token));
        Carbon::setTestNow(now()->addDays(29));
        $this->assertSame(200, $this->status($token));
        Carbon::setTestNow(now()->addDays(2)); // toplam 31 gün
        $this->assertSame(401, $this->status($token));
    }

    public function test_expired_token_is_rejected_and_a_new_login_gives_a_fresh_token(): void
    {
        $user = User::factory()->create(['email' => 'zeynep.kaya@example.com', 'password' => bcrypt('Gizli2026!x')]);
        $old = $user->createToken('old')->plainTextToken;
        Carbon::setTestNow(now()->addDays(40));
        $this->assertSame(401, $this->status($old));

        $login = $this->postJson('/api/login', ['identifier' => 'zeynep.kaya@example.com', 'password' => 'Gizli2026!x']);
        $login->assertOk();
        $this->assertSame(200, $this->status($login->json('token')));
    }
}
