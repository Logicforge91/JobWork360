<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class ProvisionWorkspace
{
    /** Creates an isolated pilot workspace; no subscription or transaction entitlement granted. */
    public function create(array $input): User
    {
        return DB::transaction(function () use ($input) {
            $password = Hash::make($input['password']);
            $user = User::forceCreate(['email' => $input['email'], 'name' => $input['name'], 'password' => $password, 'password_hash' => $password, 'status' => 'active', 'auth_version' => 1]);
            $slug = Str::slug($input['company']);
            $tenant = DB::table('tenants')->insertGetId(['slug' => substr($slug ?: 'workspace', 0, 48).'-'.bin2hex(random_bytes(8)), 'legal_name' => $input['company'], 'timezone' => 'Asia/Kolkata', 'status' => 'active', 'provisioning_state' => json_encode(['mode' => 'pilot_access_only'])]);
            $entity = DB::table('legal_entities')->insertGetId(['tenant_id' => $tenant, 'code' => 'MAIN', 'legal_name' => $input['company']]);
            $site = DB::table('sites')->insertGetId(['tenant_id' => $tenant, 'legal_entity_id' => $entity, 'code' => 'MAIN', 'name' => 'Main site']);
            DB::table('warehouses')->insert(['tenant_id' => $tenant, 'site_id' => $site, 'code' => 'MAIN', 'name' => 'Main warehouse']);
            $member = DB::table('tenant_memberships')->insertGetId(['tenant_id' => $tenant, 'user_id' => $user->id, 'status' => 'active', 'activated_at' => now()]);
            $role = DB::table('roles')->insertGetId(['tenant_id' => $tenant, 'name' => 'Workspace owner', 'status' => 'active']);
            DB::table('permissions')->insertOrIgnore(['code' => 'tenant.ten-01.getWorkspace', 'description' => 'View authorised workspace']);
            $permission = DB::table('permissions')->where('code', 'tenant.ten-01.getWorkspace')->value('id');
            DB::table('role_permissions')->insert(['tenant_id' => $tenant, 'role_id' => $role, 'permission_id' => $permission]);
            DB::table('membership_roles')->insert(['tenant_id' => $tenant, 'membership_id' => $member, 'role_id' => $role]);
            DB::table('membership_sites')->insert(['tenant_id' => $tenant, 'membership_id' => $member, 'site_id' => $site]);

            return $user;
        }, 3);
    }
}
