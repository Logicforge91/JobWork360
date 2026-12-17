<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale', config('app.locale', 'en'));
        app()->setLocale(in_array($locale, ['en', 'kn', 'hi'], true) ? $locale : 'en');

        return $next($request);
    }
}
