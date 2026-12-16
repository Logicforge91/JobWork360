<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('workspaces'));
        $middleware->alias([
            'jw.access' => \App\Http\Middleware\AccessEnabled::class,
            'jw.verified' => \App\Http\Middleware\VerifiedAccess::class,
            'jw.manufacturer' => \App\Http\Middleware\ManufacturerAccess::class,
            'jw.vendor' => \App\Http\Middleware\VendorAccess::class,
            'jw.team' => \App\Http\Middleware\TeamAccess::class,
            'jw.platform' => \App\Http\Middleware\PlatformAccess::class,
        ]);
        // Stateful API endpoints remain disabled until OpenAPI contract review.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['current_password','password','password_confirmation','code','token','mfa_setup']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson());
    })->create();
