<?php

namespace App\Http\Middleware;

use App\Modules\Tenancy\Application\Services\SessionRegistry;
use Closure;
use Illuminate\Http\Request;

final class VerifiedAccess
{
    public function handle(Request $request, Closure $next, string $stage = 'session')
    {
        $registry = app(SessionRegistry::class);
        if (! $registry->valid($request)) {
            $registry->end($request);

            return redirect()->route('login');
        }
        if (in_array($stage, ['email', 'mfa'], true) && ! $request->user()->email_verified_at) {
            return redirect()->route('verification.notice');
        }
        if ($stage === 'mfa' && (! $request->user()->mfa_confirmed_at || ! $request->session()->get('mfa_passed'))) {
            return redirect()->route('mfa.show');
        }

        return $next($request);
    }
}
