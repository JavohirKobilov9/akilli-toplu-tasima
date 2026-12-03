<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // isAdmin(): moderatör (admin) ya da başyönetici (super_admin) ve pasif değil.
        if (!$user || !$user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Bu işlem için yönetici yetkisi gereklidir.',
            ], 403);
        }

        return $next($request);
    }
}