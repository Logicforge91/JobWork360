<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;

final class ManufacturerAccess
{
    public function handle(Request $r, Closure $next, string $level = 'read')
    {
        abort_unless(config('manufacturer.enabled') && config('team.enabled'), 404);
        if (($id = $r->route('id')) !== null) {
            abort_unless(preg_match('/^[1-9][0-9]{0,19}$/D', (string) $id) && (strlen((string) $id) < 20 || strcmp((string) $id, '18446744073709551615') <= 0), 404);
        }
        $access = app(WorkspaceAccess::class);
        $w = $access->resolve($r->user()->id, (string) $r->route('tenantSlug'));
        app(TenantContext::class)->establish((string) $w->tenant_id);
        $grants = $access->permissions($w->tenant_id, $w->membership_id);
        if ($level === 'owner') {
            abort_unless($grants->contains(TeamCatalogue::OWNER), 403);
        }
        if ($level === 'notifications') {
            abort_unless($grants->contains('tenant.rpt-02.listMyNotifications'), 403);
        }
        $r->attributes->set('manufacturerWorkspace', $w);
        $r->attributes->set('manufacturerGrants', $grants);
        $response = $next($r);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
