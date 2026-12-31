<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LocalApiOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            config('app.env') === 'local'
                && in_array($request->ip(), ['127.0.0.1', '::1'], true),
            403,
            'Endpoint data hanya tersedia dari localhost saat APP_ENV=local.'
        );

        return $next($request);
    }
}
