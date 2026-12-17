<?php

use App\Http\Middleware\AccessEnabled;
use App\Http\Middleware\ManufacturerAccess;
use App\Http\Middleware\PlatformAccess;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TeamAccess;
use App\Http\Middleware\VendorAccess;
use App\Http\Middleware\VerifiedAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: SetLocale::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('workspaces'));
        $middleware->alias([
            'jw.access' => AccessEnabled::class,
            'jw.verified' => VerifiedAccess::class,
            'jw.manufacturer' => ManufacturerAccess::class,
            'jw.vendor' => VendorAccess::class,
            'jw.team' => TeamAccess::class,
            'jw.platform' => PlatformAccess::class,
        ]);
        // Stateful API endpoints remain disabled until OpenAPI contract review.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'code', 'token', 'mfa_setup']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson());
    })->create();
