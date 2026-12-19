<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\ComplaintController;
use App\Http\Controllers\Api\LineController;
use App\Http\Controllers\Api\SuperAdminController;
use App\Http\Controllers\Api\AdminComplaintController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\MessageController;

// ----------------------------------------------------
// AUTH - Giriş gerektirmeyen işlemler
// ----------------------------------------------------

Route::post('/register', [
    AuthController::class,
    'register'
])->middleware('throttle:10,1');

Route::post('/login', [
    AuthController::class,
    'login'
])->middleware('throttle:10,1');

Route::post(
    '/forgot-password/request-code',
    [
        AuthController::class,
        'requestResetCode'
    ]
)->middleware('throttle:5,1');

Route::post(
    '/forgot-password/reset',
    [
        AuthController::class,
        'resetPassword'
    ]
)->middleware('throttle:10,1');

// ----------------------------------------------------
// ŞİKAYETLER - Girişsiz erişilebilen TEK şikayet ucu: harita pinleri.
// Metin, durum, ek ve kullanıcı bilgisi dönmez. Şikayet listesi, ayrıntı, geçmiş,
// yorumlar ve şikayet oluşturma aşağıdaki oturumlu gruptadır.
// Hesapsız (misafir) şikayet, yorum ve mesajlaşma uçları kaldırıldı.
// ----------------------------------------------------
Route::get('/map/complaints', [
    ComplaintController::class,
    'mapPins'
])->middleware('throttle:60,1');

// Profil fotoğrafları: dosya adı sunucuda rastgele üretilir (tahmin edilemez).
Route::get('/profile-photos/{file}', function (string $file) {
    $path = 'profile_photos/' . $file;
    abort_unless(\Illuminate\Support\Facades\Storage::disk('public')->exists($path), 404);

    return response()->file(\Illuminate\Support\Facades\Storage::disk('public')->path($path), [
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->where('file', '[A-Za-z0-9]+\.(jpg|jpeg|png|webp)');

// ----------------------------------------------------
// HATLAR / DURAKLAR / SEFERLER
// ----------------------------------------------------

Route::get('/lines', [
    LineController::class,
    'index'
]);

Route::get('/stops', [
    LineController::class,
    'allStops'
]);

Route::get('/lines/{line}/stops', [
    LineController::class,
    'stops'
]);

Route::get('/lines/{line}/schedules', [
    LineController::class,
    'schedules'
]);

// Akıllı Taşıt Asistanı (girişsiz, sınırlı sayıda soru)
Route::post('/assistant', [\App\Http\Controllers\Api\AssistantController::class, 'reply'])
    ->middleware('throttle:30,1');
Route::post('/assistant/feedback', [\App\Http\Controllers\Api\AssistantController::class, 'feedback'])
    ->middleware('throttle:60,1');

// ----------------------------------------------------
// GİRİŞ YAPMIŞ KULLANICI İŞLEMLERİ
// ----------------------------------------------------

Route::middleware('auth:sanctum')->group(function () {

    // Asistandan yetkiliye iletme (giriş gerekir; sık tekrar edilmesin diye sınırlı).
    Route::post('/assistant/handoff', [\App\Http\Controllers\Api\AssistantController::class, 'handoff'])
        ->middleware('throttle:6,1');

    // Şikayet yazarken: benzer açık şikayetler ve kategori önerisi ({complaint} rotalarından önce).
    Route::get('/complaints/similar', [\App\Http\Controllers\Api\ComplaintSupportController::class, 'similar'])
        ->middleware('throttle:60,1');
    Route::post('/complaints/suggest-category', [\App\Http\Controllers\Api\ComplaintSupportController::class, 'suggestCategory'])
        ->middleware('throttle:60,1');
    // "Ben de yaşıyorum" desteği.
    Route::post('/complaints/{complaint}/support', [\App\Http\Controllers\Api\ComplaintSupportController::class, 'store'])
        ->middleware('throttle:30,1');
    Route::delete('/complaints/{complaint}/support', [\App\Http\Controllers\Api\ComplaintSupportController::class, 'destroy'])
        ->middleware('throttle:30,1');

    // Şikayet okuma: yalnızca üyeler (liste, ayrıntı, geçmiş, yorumlar).
    Route::get('/complaints', [ComplaintController::class, 'index']);
    Route::get('/complaints/{complaint}', [ComplaintController::class, 'show']);
    Route::get('/complaints/{complaint}/timeline', [ComplaintController::class, 'timeline']);
    Route::get('/complaints/{complaint}/comments', [CommentController::class, 'index']);

    Route::get('/complaints/{complaint}/media', [ComplaintController::class, 'media']);

    // Çözüm onayı: şikayet eden "sorun çözüldü mü?" sorusunu yanıtlar.
    Route::post('/complaints/{complaint}/resolution', [ComplaintController::class, 'respondToResolution']);

    // Şikayet eden ile belediye personeli arasındaki mesajlaşma
    Route::get('/complaints/{complaint}/messages', [MessageController::class, 'index']);
    Route::post('/complaints/{complaint}/messages', [MessageController::class, 'store'])
        ->middleware('throttle:30,1');
    Route::get('/messages/unread', [MessageController::class, 'unread']);
    Route::get('/messages/conversations', [MessageController::class, 'conversations']);

    // Moderatör puanlama (şikayet sahibi) ve puan/rozet özetleri (personel)
    Route::get('/complaints/{complaint}/rating', [\App\Http\Controllers\Api\ModeratorRatingController::class, 'show']);
    Route::post('/complaints/{complaint}/rating', [\App\Http\Controllers\Api\ModeratorRatingController::class, 'store'])
        ->middleware('throttle:20,1');
    Route::get('/moderator/performance', [\App\Http\Controllers\Api\ModeratorRatingController::class, 'mine'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class);
    // Asistan yönetimi (başyönetici): istatistik, cevaplanamayan sorular ve hazır cevaplar.
    Route::middleware(\App\Http\Middleware\EnsureAdmin::class)->prefix('super-admin/assistant')->group(function () {
        $c = \App\Http\Controllers\Api\AssistantAdminController::class;
        Route::get('/summary', [$c, 'summary']);
        Route::post('/handle', [$c, 'handle']);
        Route::get('/answers', [$c, 'index']);
        Route::post('/answers', [$c, 'store']);
        Route::put('/answers/{answer}', [$c, 'update']);
        Route::delete('/answers/{answer}', [$c, 'destroy']);
    });
    Route::get('/super-admin/moderator-performance', [\App\Http\Controllers\Api\ModeratorRatingController::class, 'overview'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read']);
    Route::post('/push-devices', [NotificationController::class, 'registerDevice']);
    Route::delete('/push-devices', [NotificationController::class, 'removeDevice']);

    // Kullanıcı bilgisi
    Route::get('/me', [
        AuthController::class,
        'me'
    ]);

    // Çıkış
    Route::post('/logout', [
        AuthController::class,
        'logout'
    ]);

    // Hesabı dondur
    Route::post('/account/freeze', [
        AuthController::class,
        'freezeAccount'
    ]);

    // Hesabı tamamen sil
    Route::delete('/account', [
        AuthController::class,
        'deleteAccount'
    ]);

    // Profil bilgilerini güncelle
    Route::patch('/profile', [
        AuthController::class,
        'updateProfile'
    ]);

    // Profil fotoğrafını güncelle
    Route::post('/profile/photo', [
        AuthController::class,
        'updateProfilePhoto'
    ]);

    // Profil fotoğrafını sil
    Route::delete('/profile/photo', [
        AuthController::class,
        'deleteProfilePhoto'
    ]);

    // E-posta değiştirme kodu iste
    Route::post('/profile/email/request-code', [
        AuthController::class,
        'requestEmailChangeCode'
    ])->middleware('throttle:5,1');

    // E-posta değiştirmeyi onayla
    Route::post('/profile/email/confirm', [
        AuthController::class,
        'confirmEmailChange'
    ])->middleware('throttle:10,1');

    // Şifre değiştir
    // Mevcut şifre deneme saldırısına karşı istek sınırı.
    Route::post('/change-password', [
        AuthController::class,
        'changePassword'
    ])->middleware('throttle:10,1');

    // Giriş yapan kullanıcının şikayetleri
    Route::get('/my-complaints', [
        ComplaintController::class,
        'myComplaints'
    ]);

    // Yeni şikayet oluştur
    Route::post('/complaints', [
        ComplaintController::class,
        'store'
    ]);

    // Kendi şikayetini sil
    Route::delete('/complaints/{complaint}', [
        ComplaintController::class,
        'destroy'
    ]);

    // Şikayete yorum ekle
    Route::post(
        '/complaints/{complaint}/comments',
        [CommentController::class, 'store']
    );

    // Yoruma Like / Dislike
    Route::post(
        '/comments/{comment}/reaction',
        [CommentController::class, 'react']
    );

    // Kendi yorumunu sil
    Route::delete(
        '/comments/{comment}',
        [CommentController::class, 'destroy']
    );

    // Yalnızca süper yöneticinin yardımcı adminleri listelemesi
    Route::get('/super-admin/admins', [
        SuperAdminController::class,
        'admins'
    ]);

    // Süper yönetici yeni yardımcı admin oluşturur.
    Route::post('/super-admin/admins', [
        SuperAdminController::class,
        'store'
    ]);

    // Süper yönetici yardımcı admin bilgilerini düzenler.
    Route::patch('/super-admin/admins/{admin}', [
        SuperAdminController::class,
        'update'
    ]);

    // Hesabı silmeden sadece admin yetkisini kaldırır.
    Route::patch('/super-admin/admins/{admin}/revoke', [
        SuperAdminController::class,
        'revoke'
    ]);

    // Aktif normal kullanıcıları listele (önceden yetkisi kaldırılanlar dahil).
    Route::get('/super-admin/users', [
        SuperAdminController::class,
        'users'
    ]);

    // Hat sorumluları (yalnızca Yönetici): tek hat ata / eşit dağıt.
    Route::put('/super-admin/lines/{line}/responsible', [
        SuperAdminController::class,
        'setLineResponsible'
    ]);

    Route::post('/super-admin/lines/distribute-evenly', [
        SuperAdminController::class,
        'distributeLinesEvenly'
    ]);

    // Moderatör hesabını pasife alma / yeniden etkinleştirme (yalnızca başyönetici).
    Route::patch('/super-admin/admins/{admin}/disable', [
        SuperAdminController::class,
        'disable'
    ]);

    Route::patch('/super-admin/admins/{admin}/enable', [
        SuperAdminController::class,
        'enable'
    ]);

    // Seçilen normal kullanıcıya yeniden admin yetkisi ver.
    Route::patch('/super-admin/users/{user}/promote', [
        SuperAdminController::class,
        'promote'
    ]);
});

// ----------------------------------------------------
// YÖNETİCİYE ÖZEL ŞİKAYET LİSTESİ - AD VE E-POSTA
// Anonim ve normal kullanıcılar bu veriye erişemez.
// ----------------------------------------------------
Route::get('/admin/complaints', [
    AdminComplaintController::class,
    'index'
])->middleware([
    'auth:sanctum',
    \App\Http\Middleware\EnsureAdmin::class,
]);

// Personel analizi: trend ve çözüm süreleri.
Route::get('/admin/analytics', [\App\Http\Controllers\Api\AnalyticsController::class, 'index'])
    ->middleware(['auth:sanctum', \App\Http\Middleware\EnsureAdmin::class]);

// ----------------------------------------------------
// ŞİKAYET DURUM GÜNCELLEME (YÖNETİCİ YETKİSİ GEREKİR)
// ----------------------------------------------------

// Resmi yanıt (durum değiştirmeden).
Route::patch('/complaints/{complaint}/reply', [ComplaintController::class, 'reply'])
    ->middleware(['auth:sanctum', \App\Http\Middleware\EnsureAdmin::class]);

Route::patch('/complaints/{complaint}/status', [
    ComplaintController::class,
    'updateStatus'
])->middleware([
    'auth:sanctum',
    \App\Http\Middleware\EnsureAdmin::class,
]);

// Hat yönetimi: mevcut genel hat endpointleri korunur.
Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureAdmin::class])
    ->prefix('admin')->group(function () {
        Route::get('/lines', [LineController::class, 'adminIndex']);
        Route::get('/lines/{line}', [LineController::class, 'adminShow']);
        Route::put('/lines/{line}', [LineController::class, 'adminUpdate']);
    });

// Dahili notlar: yalnızca belediye personeli (şikayet edene ve misafire gösterilmez).
Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureAdmin::class])->group(function () {
    Route::get('/complaints/{complaint}/notes', [\App\Http\Controllers\Api\NoteController::class, 'index']);
    Route::post('/complaints/{complaint}/notes', [\App\Http\Controllers\Api\NoteController::class, 'store'])
        ->middleware('throttle:60,1');
    Route::delete('/notes/{note}', [\App\Http\Controllers\Api\NoteController::class, 'destroy']);
});
