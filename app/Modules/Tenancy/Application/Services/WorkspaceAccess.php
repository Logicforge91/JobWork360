<?php

namespace App\Modules\Tenancy\Application\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class WorkspaceAccess
{
    private function base(int|string $user)
    {
        return DB::table('tenant_memberships as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')
            ->where('m.user_id', $user)->where('m.status', 'active')->whereNull('m.revoked_at')->where('t.status', 'active');
    }

    public function list(int|string $user): Collection
    {
        // Vendor identities never inherit internal workspace access through a role alone.
        return $this->base($user)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_memberships as v')->whereColumn('v.tenant_id', 'm.tenant_id')->whereColumn('v.membership_id', 'm.id'))
            ->select('t.slug', 't.legal_name', 't.id as tenant_id', 'm.id as membership_id')->get()->filter(fn ($w) => $this->permissions($w->tenant_id, $w->membership_id)->contains('tenant.ten-01.getWorkspace'))->values();
    }

    public function permissions(int|string $tenant, int|string $membership): Collection
    {
        return DB::table('membership_roles as mr')->join('roles as r', fn ($j) => $j->on('r.id', '=', 'mr.role_id')->on('r.tenant_id', '=', 'mr.tenant_id'))
            ->join('role_permissions as rp', fn ($j) => $j->on('rp.role_id', '=', 'r.id')->on('rp.tenant_id', '=', 'r.tenant_id'))->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('mr.tenant_id', $tenant)->where('mr.membership_id', $membership)->where('r.status', 'active')->distinct()->pluck('p.code');
    }

    public function resolve(int|string $user, string $slug): object
    {
        return $this->list($user)->firstWhere('slug', $slug) ?? abort(404);
    }

    public function sites(object $workspace): Collection
    {
        return DB::table('membership_sites as ms')->join('sites as s', fn ($j) => $j->on('s.id', '=', 'ms.site_id')->on('s.tenant_id', '=', 'ms.tenant_id'))
            ->where('ms.tenant_id', $workspace->tenant_id)->where('ms.membership_id', $workspace->membership_id)->where('s.status', 'active')->select('s.id', 's.name', 's.code')->get();
    }
}
