<?php

namespace Database\Seeders;

use App\Modules\Tenancy\Application\Services\ProvisionWorkspace;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class AdminSeeder extends Seeder
{
    private const MFA_SECRET = 'JBSWY3DPEHPK3PXP';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Demo admins are local/testing only.');
        }

        foreach ([
            ['platform-admin@jobwork360.test', 'JobWork360 Platform Admin', 'super_admin', 'JobWork360-Fake-2026!', '0123456789abcdef0123456789abcdef'],
            ['platformviewer@jobwork360.test', 'JobWork360 Platform Viewer', 'platform_viewer', 'JwDemo@2026!', '1123456789abcdef0123456789abcdef'],
            ['billingoperator@jobwork360.test', 'JobWork360 Billing Operator', 'billing_operator', 'JwDemo@2026!', '2123456789abcdef0123456789abcdef'],
        ] as [$email, $name, $role, $password, $recovery]) {
            $hash = Hash::make($password);
            $user = User::query()->where('email', $email)->first();

            if (! $user) {
                $user = User::forceCreate([
                    'email' => $email,
                    'name' => $name,
                    'password' => $hash,
                    'password_hash' => $hash,
                    'email_verified_at' => now(),
                    'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET),
                    'mfa_confirmed_at' => now(),
                    'status' => 'active',
                    'auth_version' => 1,
                ]);
            } else {
                $user->forceFill([
                    'name' => $name,
                    'password' => $hash,
                    'password_hash' => $hash,
                    'email_verified_at' => now(),
                    'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET),
                    'mfa_confirmed_at' => now(),
                    'status' => 'active',
                ])->save();
            }

            DB::table('platform_admins')->updateOrInsert(
                ['user_id' => $user->id],
                ['role_code' => $role, 'status' => 'active', 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now()],
            );
            DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();
            DB::table('mfa_recovery_codes')->insert([
                'user_id' => $user->id,
                'code_hash' => hash('sha256', $recovery),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->manufacturerRoles();
        $this->vendorAccounts();
    }

    private function manufacturerRoles(): void
    {
        $tenant = DB::table('tenants')->orderBy('id')->first();
        if (! $tenant) {
            app(ProvisionWorkspace::class)->create([
                'email' => 'manufacturer-owner@jobwork360.test',
                'name' => 'Demo Manufacturer Owner',
                'company' => 'JobWork360 Demo Manufacturing',
                'password' => 'JwDemo@2026!',
            ]);
            $tenant = DB::table('tenants')->orderBy('id')->first();
        }
        $site = $tenant ? DB::table('sites')->where('tenant_id', $tenant->id)->orderBy('id')->first() : null;
        if (! $tenant || ! $site) {
            return;
        }

        $catalogue = app(TeamCatalogue::class);
        $catalogue->seed();
        // Demo roles share the complete operational catalogue, but the protected
        // owner grant must remain exclusive to the provisioned workspace owner.
        $permissions = DB::table('permissions')->where('code', '!=', TeamCatalogue::OWNER)->pluck('id', 'code');
        $ownerPermissionId = DB::table('permissions')->where('code', TeamCatalogue::OWNER)->value('id');
        $ownerRoleId = DB::table('roles')->where('tenant_id', $tenant->id)->where('name', 'Workspace owner')->value('id');
        if ($ownerRoleId && $ownerPermissionId) {
            DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $tenant->id, 'role_id' => $ownerRoleId, 'permission_id' => $ownerPermissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        $accounts = [
            ['manufacturer@jobwork360.test', 'Manufacturer Admin', 'Manufacturer Admin'],
            ['plantmanager@jobwork360.test', 'Plant Manager', 'Plant Manager'],
            ['production@jobwork360.test', 'Production Manager', 'Production Manager'],
            ['purchase@jobwork360.test', 'Purchase Manager', 'Purchase Manager'],
            ['vendormanager@jobwork360.test', 'Vendor Manager', 'Vendor Manager'],
            ['inventory@jobwork360.test', 'Inventory Manager', 'Inventory Manager'],
            ['storekeeper@jobwork360.test', 'Storekeeper', 'Storekeeper'],
            ['coordinator@jobwork360.test', 'Job Work Coordinator', 'Job Work Coordinator'],
            ['dispatch@jobwork360.test', 'Dispatch Officer', 'Dispatch Officer'],
            ['receipt@jobwork360.test', 'Material Receipt Officer', 'Material Receipt Officer'],
            ['qc@jobwork360.test', 'Quality Inspector', 'Quality Inspector'],
            ['qcmanager@jobwork360.test', 'Quality Manager', 'Quality Manager'],
            ['reconciliation@jobwork360.test', 'Reconciliation Officer', 'Reconciliation Officer'],
            ['accountant@jobwork360.test', 'Accountant', 'Accountant'],
            ['finance@jobwork360.test', 'Finance Manager', 'Finance Manager'],
            ['payment@jobwork360.test', 'Payment Officer', 'Payment Officer'],
            ['gst@jobwork360.test', 'GST Officer', 'GST Officer'],
            ['compliance@jobwork360.test', 'Compliance Officer', 'Compliance Officer'],
            ['documents@jobwork360.test', 'Document Controller', 'Document Controller'],
            ['mis@jobwork360.test', 'MIS Analyst', 'MIS Analyst'],
            ['auditor@jobwork360.test', 'Auditor', 'Auditor'],
            ['integration@jobwork360.test', 'Integration Manager', 'Integration Manager'],
            ['employee@jobwork360.test', 'Read-only Employee', 'Read-only Employee'],
        ];

        foreach ($accounts as [$email, $name, $roleName]) {
            $hash = Hash::make('JwDemo@2026!');
            $user = User::query()->where('email', $email)->first();
            if (! $user) {
                $user = User::forceCreate([
                    'email' => $email, 'name' => $name, 'password' => $hash, 'password_hash' => $hash,
                    'email_verified_at' => now(), 'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET),
                    'mfa_confirmed_at' => now(), 'status' => 'active', 'auth_version' => 1,
                ]);
            } else {
                $user->forceFill(['name' => $name, 'password' => $hash, 'password_hash' => $hash, 'email_verified_at' => now(), 'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET), 'mfa_confirmed_at' => now(), 'status' => 'active'])->save();
            }

            $membership = DB::table('tenant_memberships')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
            $membershipId = $membership?->id ?? DB::table('tenant_memberships')->insertGetId(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active', 'activated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $roleId = DB::table('roles')->where('tenant_id', $tenant->id)->where('name', $roleName)->value('id');
            if (! $roleId) {
                $roleId = DB::table('roles')->insertGetId(['tenant_id' => $tenant->id, 'name' => $roleName, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($ownerPermissionId) {
                DB::table('role_permissions')->where('tenant_id', $tenant->id)->where('role_id', $roleId)->where('permission_id', $ownerPermissionId)->delete();
            }
            foreach ($permissions as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $tenant->id, 'role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('membership_roles')->insertOrIgnore(['tenant_id' => $tenant->id, 'membership_id' => $membershipId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('membership_sites')->insertOrIgnore(['tenant_id' => $tenant->id, 'membership_id' => $membershipId, 'site_id' => $site->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function vendorAccounts(): void
    {
        $tenant = DB::table('tenants')->orderBy('id')->first();
        if (! $tenant) {
            return;
        }

        $vendor = DB::table('vendors')->where('tenant_id', $tenant->id)->where('code', 'VEND-DEMO')->first();
        if (! $vendor) {
            $vendorId = DB::table('vendors')->insertGetId([
                'tenant_id' => $tenant->id, 'code' => 'VEND-DEMO',
                'legal_name' => 'Apex Industrial Services', 'display_name' => 'Apex Industrial Services',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $vendorId = $vendor->id;
        }

        foreach ([
            ['vendoradmin@jobwork360.test', 'Vendor Admin'],
            ['vendorsupervisor@jobwork360.test', 'Vendor Supervisor'],
            ['vendoroperator@jobwork360.test', 'Vendor Operator'],
            ['vendoraccounts@jobwork360.test', 'Vendor Accountant'],
        ] as [$email, $name]) {
            $hash = Hash::make('JwDemo@2026!');
            $user = User::query()->where('email', $email)->first();
            if (! $user) {
                $user = User::forceCreate([
                    'email' => $email, 'name' => $name, 'password' => $hash, 'password_hash' => $hash,
                    'email_verified_at' => now(), 'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET),
                    'mfa_confirmed_at' => now(), 'status' => 'active', 'auth_version' => 1,
                ]);
            } else {
                $user->forceFill(['name' => $name, 'password' => $hash, 'password_hash' => $hash, 'email_verified_at' => now(), 'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET), 'mfa_confirmed_at' => now(), 'status' => 'active'])->save();
            }

            $contact = DB::table('vendor_contacts')->where('tenant_id', $tenant->id)->where('vendor_id', $vendorId)->where('email', $email)->first();
            $contactId = $contact?->id ?? DB::table('vendor_contacts')->insertGetId(['tenant_id' => $tenant->id, 'vendor_id' => $vendorId, 'name' => $name, 'email' => $email, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $membership = DB::table('tenant_memberships')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
            $membershipId = $membership?->id ?? DB::table('tenant_memberships')->insertGetId(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active', 'activated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vendor_memberships')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'vendor_id' => $vendorId, 'membership_id' => $membershipId],
                ['contact_id' => $contactId, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            );
            $this->command?->info("Seeded vendor demo account: {$email}");
        }
    }
}
