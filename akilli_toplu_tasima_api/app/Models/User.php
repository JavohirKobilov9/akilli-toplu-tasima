<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'profile_photo_path',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // Mobil uygulama ve web paneli fotoğrafı bu adresten gösterir.
    protected $appends = ['profile_photo_url'];

    public function getProfilePhotoUrlAttribute(): ?string
    {
        $path = $this->attributes['profile_photo_path'] ?? null;

        // url() isteğin geldiği adresi kullanır (emülatör, web ve gerçek telefon için doğru olur).
        return $path ? url('api/profile-photos/' . basename($path)) : null;
    }

    protected $casts = [
        'email_verified_at' => 'datetime',
        'frozen_at' => 'datetime',
        'disabled_at' => 'datetime',
        'failed_login_attempts' => 'integer',
        'must_reset_password' => 'boolean',
    ];

    // Kullanıcı normal yönetici veya süper yönetici mi?
    public function isAdmin(): bool
    {
        // Pasife alınan hesap hiçbir yönetim yetkisi taşımaz.
        return $this->disabled_at === null && in_array(
            $this->role,
            ['admin', 'super_admin'],
            true
        );
    }

    // Kullanıcı süper yönetici mi?
    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }
}