<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class AccessEnabled
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('access.enabled'), 404);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
