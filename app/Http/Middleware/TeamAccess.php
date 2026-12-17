<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;

final class TeamAccess
{
    public function handle(Request $r, Closure $next, string $level = 'read')
    {
        abort_unless(config('team.enabled'), 404);
        $access = app(WorkspaceAccess::class);
        $w = $access->resolve($r->user()->id, (string) $r->route('tenantSlug'));
        app(TenantContext::class)->establish((string) $w->tenant_id);
        $grants = $access->permissions($w->tenant_id, $w->membership_id);
        if ($level === 'owner') {
            abort_unless($grants->contains(TeamCatalogue::OWNER), 403);
        }
        if (! $r->isMethodSafe()) {
            abort_unless(time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('team.write_mfa_minutes') * 60, 403, 'Sign in again and complete MFA before changing access.');
        }
        $r->attributes->set('teamWorkspace', $w);
        $r->attributes->set('teamGrants', $grants);
        $response = $next($r);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
