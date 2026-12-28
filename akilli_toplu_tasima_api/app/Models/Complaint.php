<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Complaint extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'category',
        'description',
        'line_id',
        'stop_id',
        'vehicle_plate',
        'latitude',
        'longitude',
        'line',
        'stop',
        'status',
        'is_synthetic',
    ];


    protected $casts = [
        'is_synthetic' => 'boolean',
        'is_support_request' => 'boolean',
        'resolved_at' => 'datetime',
    ];


    // Misafir iletişim bilgileri JSON çıktısında gizlenir.
    protected $hidden = [
        'guest_email',
        'guest_email_verified_at',
        'guest_phone',
        'guest_phone_verified_at',
        // Misafir takip kodunun özeti (kodun kendisi saklanmaz).
        'guest_token_hash',
        // Çözümü bildiren personelin kimliği herkese açık çıktıda görünmez.
        'resolved_by',
        // İlgilenen moderatörün kimliği de gizlidir; kullanıcı yalnızca resmi yanıtı görür.
        'moderator_id',
    ];

    // Topluluk listesinde ve haritada görünenler: reddedilmemiş ve kapanmamış olanlar.
    // Çözüldü olanlar, kullanıcı onayı beklenirken görünür.
    public function scopePubliclyListed($query)
    {
        // Asistan talepleri (özel) topluluk listelerinde görünmez.
        return $query->where('complaints.is_support_request', false)
            ->where('complaints.status', '!=', 'Reddedildi')
            ->where(function ($q) {
                $q->where('complaints.status', '!=', 'Çözüldü')
                    ->orWhere('complaints.resolution_state', 'pending');
            });
    }

    // Çözülen şikayet bu kadar gün sonra arşive kalkar: üyelere görünmez, kayıt silinmez
    // (sahibi ve personel görmeye devam eder; puan ve analizler korunur).
    public const ARCHIVE_DAYS = 30;

    // "Çözülenler" sekmesi: kapanmış ve arşive kalkmamış çözümler (onaylanan, süre dolunca kapanan
    // ve onay adımı olmayan eski kayıtlar). Onay bekleyenler hâlâ "Güncel"dedir.
    public function scopeResolvedListed($query)
    {
        return $query->where('complaints.is_support_request', false)
            ->where('complaints.status', 'Çözüldü')
            ->where(function ($q) {
                $q->whereNull('complaints.resolution_state')
                    ->orWhere('complaints.resolution_state', '!=', 'pending');
            })
            // Eski kayıtlarda çözüm zamanı yoksa son güncelleme kullanılır.
            ->whereRaw('COALESCE(complaints.resolved_at, complaints.updated_at) >= ?', [now()->subDays(self::ARCHIVE_DAYS)]);
    }

    public function rating()
    {
        return $this->hasOne(ModeratorRating::class);
    }

    // Üyelere ve personele gösterilen çözüm puanı: yalnızca yıldız, yorum ve kişi bilgisi yok.
    public function publicRatingScore(): ?int
    {
        return $this->isClosed() ? $this->rating?->score : null;
    }

    // Çözümü kapanmış şikayet yalnızca okunur: yeni yorum alınmaz.
    public function isClosed(): bool
    {
        return $this->status === 'Çözüldü' && $this->resolution_state !== 'pending';
    }

    // Üyenin bu şikayeti açıp açamayacağı: personel, sahibi ya da topluluğa açık (güncel/çözülen) şikayet.
    public function isVisibleTo(User $user): bool
    {
        return $user->isAdmin()
            || ($this->user_id !== null && (int) $this->user_id === (int) $user->id)
            || static::whereKey($this->id)->publiclyListed()->exists()
            || static::whereKey($this->id)->resolvedListed()->exists();
    }

    // Hesabı olmayan kaydın listede görünen adı. Yalnızca sentetik veride üretilen ad gösterilir.
    public function guestDisplayName(): string
    {
        return $this->is_synthetic && filled($this->guest_name) ? $this->guest_name : 'Misafir Kullanıcı';
    }

    public function moderator()
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }

    // Hesapsız misafirin takip koduyla bu şikayetin sahibi olup olmadığı.
    public function guestTokenMatches(?string $token): bool
    {
        return $this->user_id === null
            && $this->guest_token_hash !== null
            && is_string($token)
            && $token !== ''
            && hash_equals($this->guest_token_hash, hash('sha256', $token));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function line()
    {
        return $this->belongsTo(Line::class);
    }

    public function stop()
    {
        return $this->belongsTo(Stop::class);
    }

    // "Ben de yaşıyorum" diyerek bu şikayeti destekleyen üyeler.
    public function supporters()
    {
        return $this->belongsToMany(User::class, 'complaint_supports')->withTimestamps();
    }

    // Personel panelindeki öncelik nedenleri (anahtar kelime + destek sayısı).
    public function urgencyReasons(?int $supportCount = null): array
    {
        return \App\Support\ComplaintInsights::urgencyReasons(
            $this->title,
            $this->description,
            $supportCount ?? (int) ($this->supporters_count ?? $this->supporters()->count()),
        );
    }

    public function comments()
    {
        return $this->hasMany(ComplaintComment::class);
    }
}
