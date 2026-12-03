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
        });
    }
}
