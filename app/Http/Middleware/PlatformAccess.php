<?php

namespace App\Http\Middleware;

use App\Modules\Tenancy\Application\Services\PlatformAccess as Access;
use Closure;
use Illuminate\Http\Request;

final class PlatformAccess
{
    public function handle(Request $request, Closure $next, string $permission = 'read')
    {
        app(Access::class)->assert($request, $permission);

        return $next($request);
    }
}
