<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PlatformPanelSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Platform panel demo data is local/testing only.');
        }

        $now = now();
        $admin = DB::table('users')->where('email', 'platform-admin@jobwork360.test')->first();

        if (! $admin) {
            $this->command?->warn('A verified platform admin user was not found; platform panel demo data was skipped.');

            return;
        }

        $tenant = DB::table('tenants')->updateOrInsert(
            ['slug' => 'demo-platform-tenant'],
            [
                'legal_name' => 'JobWork360 Demo Organisation',
                'timezone' => 'Asia/Kolkata',
                'status' => 'active',
                'provisioning_state' => json_encode(['source' => 'PlatformPanelSeeder']),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );
        $tenantId = DB::table('tenants')->where('slug', 'demo-platform-tenant')->value('id');

        DB::table('plans')->updateOrInsert(
            ['code' => 'demo-standard'],
            [
                'version' => 1,
                'name' => 'Demo Standard',
                'monthly_price' => 4999.000,
                'currency' => 'INR',
                'features' => 'Tenant operations, reporting and audit access',
                'limits_json' => json_encode(['users' => 25, 'sites' => 5]),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        DB::table('platform_subscriptions')->updateOrInsert(
            ['tenant_id' => $tenantId, 'plan_code' => 'demo-standard'],
            ['plan_version' => 1, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        );

        DB::table('subscriptions')->updateOrInsert(
            ['tenant_id' => $tenantId, 'external_ref' => 'DEMO-SUB-001'],
            [
                'plan_id' => 1,
                'status' => 'active',
                'start_at' => $now,
                'end_at' => $now->copy()->addYear(),
                'entitlement_snapshot' => json_encode(['plan' => 'demo-standard', 'version' => 1]),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        DB::table('tenant_memberships')->updateOrInsert(
            ['tenant_id' => $tenantId, 'user_id' => $admin->id],
            ['status' => 'active', 'access_version' => 1, 'activated_at' => $now, 'created_at' => $now, 'updated_at' => $now],
        );

        DB::table('platform_admins')->updateOrInsert(
            ['user_id' => $admin->id],
            ['role_code' => 'super_admin', 'status' => 'active', 'granted_at' => $now, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now],
        );

        DB::table('platform_audit_events')->insert([
            'tenant_id' => $tenantId,
            'actor_user_id' => $admin->id,
            'action_code' => 'seed.platform.panel',
            'resource_type' => 'platform_admin',
            'resource_id' => $admin->id,
            'correlation_id' => (string) Str::uuid(),
            'occurred_at' => $now,
            'reason' => 'Local platform panel demo seed',
            'after_json' => json_encode(['role_code' => 'super_admin', 'tenant_id' => $tenantId]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('auth_sessions')->where('user_id', $admin->id)->update(['revoked_at' => $now, 'updated_at' => $now]);
        $this->command?->info('Seeded Super Admin platform panel data.');
    }
}
