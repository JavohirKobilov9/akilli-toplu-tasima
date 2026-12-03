<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // Oturumsuz API isteği, "Accept" başlığı olmasa da 500 değil 401 döner.
        $this->renderable(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });

        // Silinmiş/bulunamayan kayıt: Laravel'in İngilizce "No query results for model ..." iletisi
        // yerine kullanıcıya gösterilebilecek Türkçe bir ileti döner (durum kodu yine 404).
        $this->renderable(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, $request) {
            $missing = $e->getPrevious();
            if ($request->is('api/*') && $missing instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                $message = match ($missing->getModel()) {
                    \App\Models\Complaint::class => 'Bu şikayet bulunamadı; silinmiş olabilir.',
                    \App\Models\ComplaintComment::class => 'Bu yorum bulunamadı; silinmiş olabilir.',
                    \App\Models\User::class => 'Bu kullanıcı bulunamadı.',
                    default => 'Kayıt bulunamadı; silinmiş olabilir.',
                };

                return response()->json(['success' => false, 'message' => $message], 404);
            }
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'Aradığınız kayıt ya da adres bulunamadı.'], 404);
            }
        });

        // Çok sık istek: "Too Many Attempts." yerine Türkçe ileti; bekleme süresi başlıkta kalır.
        $this->renderable(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json(
                    ['success' => false, 'message' => 'Çok sık deneme yaptınız. Lütfen biraz bekleyip tekrar deneyin.'],
                    429,
                    $e->getHeaders()
                );
            }
        });

        // Yetkisiz işlem: yalnızca Laravel'in varsayılan İngilizce iletisi Türkçeye çevrilir;
        // denetleyicide yazılmış Türkçe iletiler olduğu gibi kalır.
        $this->renderable(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, $request) {
            if ($request->is('api/*') && in_array($e->getMessage(), ['', 'Forbidden', 'This action is unauthorized.'], true)) {
                return response()->json(['success' => false, 'message' => 'Bu işlem için yetkiniz yok.'], 403);
            }
        });
    }
}
