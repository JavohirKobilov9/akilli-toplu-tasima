<?php

namespace Tests\Feature;

use App\Models\EmailChangeCode;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

class ProfileDetailsTest extends TestCase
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

    public function test_phone_change_requires_password_and_a_valid_unique_number(): void
    {
        $other = User::factory()->create();
        $other->phone = '5550000000';
        $other->save();
        $user = $this->manager();
        Sanctum::actingAs($user);

        $this->patchJson('/api/profile', ['name' => 'Ad Soyad', 'phone' => '05551234567'])->assertStatus(422);
        $this->patchJson('/api/profile', ['name' => 'Ad Soyad', 'phone' => '05551234567', 'current_password' => 'yanlis'])->assertStatus(422);
        $this->patchJson('/api/profile', ['name' => 'Ad Soyad', 'phone' => '123', 'current_password' => 'password'])->assertStatus(422);
        $this->patchJson('/api/profile', ['name' => 'Ad Soyad', 'phone' => '0555 000 00 00', 'current_password' => 'password'])->assertStatus(422);
        $this->assertNull($user->fresh()->phone);

        $this->patchJson('/api/profile', ['name' => 'Ad Soyad', 'phone' => '+90 555 123 45 67', 'current_password' => 'password'])->assertOk();
        $this->assertSame('5551234567', $user->fresh()->phone);

        // Mobil uygulama yalnızca ad gönderir: telefon korunur ve şifre istenmez.
        $this->patchJson('/api/profile', ['name' => 'Yeni Ad'])->assertOk();
        $this->assertSame('5551234567', $user->fresh()->phone);

        // Aynı numarayı yeniden göndermek şifre istemez.
        $this->patchJson('/api/profile', ['name' => 'Yeni Ad', 'phone' => '05551234567'])->assertOk();
    }

    public function test_phone_cannot_be_removed_when_there_is_no_email(): void
    {
        $user = $this->manager();
        $user->email = null;
        $user->phone = '5551112233';
        $user->save();
        Sanctum::actingAs($user);

        $this->patchJson('/api/profile', ['name' => 'Ad Soyad', 'phone' => '', 'current_password' => 'password'])->assertStatus(422);
        $this->assertSame('5551112233', $user->fresh()->phone);
    }

    public function test_manager_can_change_own_email_with_an_emailed_code(): void
    {
        Mail::fake();
        $user = $this->manager();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/email/request-code', ['email' => 'yeni@example.com', 'current_password' => 'yanlis'])->assertStatus(422);
        $this->postJson('/api/profile/email/request-code', ['email' => 'yeni@example.com', 'current_password' => 'password'])->assertOk();

        // E-posta, kod doğrulanana kadar değişmez.
        $this->assertNotSame('yeni@example.com', $user->fresh()->email);

        // Testte kodu bilinen bir değerle değiştiriyoruz (gerçek kod e-postayla gider).
        EmailChangeCode::where('user_id', $user->id)->update(['code_hash' => Hash::make('123456')]);
        $this->postJson('/api/profile/email/confirm', ['code' => '000000'])->assertStatus(422);
        $this->postJson('/api/profile/email/confirm', ['code' => '123456'])->assertOk();

        $this->assertSame('yeni@example.com', $user->fresh()->email);
    }

    public function test_profile_photo_can_be_uploaded_served_and_deleted(): void
    {
        Storage::fake('public');
        $user = $this->manager();
        Sanctum::actingAs($user);

        $this->post('/api/profile/photo', ['photo' => UploadedFile::fake()->create('ben.jpg', 20, 'image/jpeg')], ['Accept' => 'application/json'])
            ->assertOk();

        $url = $this->getJson('/api/me')->json('user.profile_photo_url');
        $this->assertNotNull($url);
        $this->get(parse_url($url, PHP_URL_PATH))->assertOk();

        $this->deleteJson('/api/profile/photo')->assertOk();
        $this->assertNull($this->getJson('/api/me')->json('user.profile_photo_url'));
        $this->get(parse_url($url, PHP_URL_PATH))->assertNotFound();

        $this->post('/api/profile/photo', ['photo' => UploadedFile::fake()->create('zararli.php', 10, 'text/x-php')], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_photo_route_does_not_serve_other_paths(): void
    {
        $this->get('/api/profile-photos/..%2F..%2F.env')->assertNotFound();
        $this->get('/api/profile-photos/secret.txt')->assertNotFound();
    }
}
