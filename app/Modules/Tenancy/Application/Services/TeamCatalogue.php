<?php

namespace App\Modules\Tenancy\Application\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TeamCatalogue
{
    public const WORKSPACE = 'tenant.ten-01.getWorkspace';

    public const OWNER = 'tenant.access.owner'; // never delegated by a tenant UI

    public function groups(): array
    {
        return config('team.catalogue', []);
    }

    public function assignable(): Collection
    {
        return collect($this->groups())->flatMap(fn ($g) => $g);
    }

    public function seed(): void
    {
        $entries = $this->assignable()->all() + [
            self::WORKSPACE => 'View authorised workspace', self::OWNER => 'Manage tenant team (protected owner grant)',
            'tenant.doc-01.view' => 'View compliance documents', 'tenant.doc-01.upload' => 'Upload compliance documents',
            'tenant.doc-01.review' => 'Review compliance documents', 'tenant.doc-01.download' => 'Download compliance documents',
            'tenant.doc-01.audit' => 'View compliance document audit history',
            'tenant.gst-01.view' => 'View GST preparation', 'tenant.gst-01.prepare' => 'Prepare GST records',
            'tenant.gst-01.review' => 'Review GST records', 'tenant.gst-01.reports' => 'View GST reports',
            'tenant.api-01.read' => 'Read integration API data', 'tenant.api-01.ingest' => 'Ingest integration references',
            'tenant.api-01.manage' => 'Manage integration credentials',
        ];
        foreach ($entries as $code => $label) {
            DB::table('permissions')->insertOrIgnore(['code' => $code, 'description' => mb_substr($label, 0, 255)]);
        }
    }

    public function ownerRole(int|string $tenant): ?object
    {
        return DB::table('roles as r')->join('role_permissions as rp', fn ($j) => $j->on('rp.role_id', '=', 'r.id')->on('rp.tenant_id', '=', 'r.tenant_id'))->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('r.tenant_id', $tenant)->where('p.code', self::OWNER)->select('r.*')->first();
    }

    // Called only by fresh workspace provisioning or explicitly confirmed privileged CLI.
    public function grantOwner(int|string $tenant, int|string $membership): void
    {
        $this->seed();
        $role = $this->ownerRole($tenant);
        abort_if($role && DB::table('membership_roles')->where('tenant_id', $tenant)->where('role_id', $role->id)->where('membership_id', '!=', $membership)->exists(), 409, 'An owner already exists; use a reviewed recovery procedure.');
        if (! $role) {
            $id = DB::table('roles')->insertGetId(['tenant_id' => $tenant, 'name' => 'Protected workspace administrator', 'status' => 'active']);
            foreach ([self::WORKSPACE, self::OWNER] as $code) {
                DB::table('role_permissions')->insert(['tenant_id' => $tenant, 'role_id' => $id, 'permission_id' => DB::table('permissions')->where('code', $code)->value('id')]);
            }
        } else {
            abort_unless($role->status === 'active', 409);
            $id = $role->id;
        }
        DB::table('membership_roles')->insertOrIgnore(['tenant_id' => $tenant, 'membership_id' => $membership, 'role_id' => $id]);
    }
}
