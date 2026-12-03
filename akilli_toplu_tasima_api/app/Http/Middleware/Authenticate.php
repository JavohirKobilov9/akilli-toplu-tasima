<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        // API istekleri yönlendirilmez; 401 döner (bkz. App\Exceptions\Handler).
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            return route('login');
        }
    }
}
