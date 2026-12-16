<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use Closure;
use Illuminate\Http\Request;

final class VendorAccess
{
    public function handle(Request $r, Closure $next)
    {
        abort_unless(config('vendorportal.enabled'), 404);
        foreach (['vendorId', 'id'] as $key) {
            if (($id = $r->route($key)) !== null) {
                abort_unless(preg_match('/^[1-9][0-9]{0,19}$/D', (string) $id) && (strlen((string) $id) < 20 || strcmp((string) $id, '18446744073709551615') <= 0), 404);
            }
        }
        $w = app(VendorWorkspace::class)->resolve($r->user()->id, (string) $r->route('tenantSlug'), (string) $r->route('vendorId'));
        app(TenantContext::class)->establish((string) $w->tenant_id);
        $r->attributes->set('vendorWorkspace', $w);
        $response = $next($r);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
