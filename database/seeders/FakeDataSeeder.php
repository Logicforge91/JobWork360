<?php

namespace Database\Seeders;

use App\Modules\Tenancy\Application\Services\ProvisionWorkspace;
use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class FakeDataSeeder extends Seeder
{
    private const PASSWORD = 'JobWork360-Fake-2026!';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Fake data is local/testing only.');
        }

        $this->plans();
        $this->platformUsers();

        foreach ([
            ['owner@apex-precision.test', 'Apex Precision Components', 'Apex Precision Owner'],
            ['owner@orbit-fabrication.test', 'Orbit Fabrication Works', 'Orbit Fabrication Owner'],
            ['owner@northstar-finishers.test', 'Northstar Surface Finishers', 'Northstar Workspace Owner'],
        ] as [$email, $company, $name]) {
            $user = User::query()->where('email', $email)->first();

            if (! $user) {
                $user = app(ProvisionWorkspace::class)->create([
                    'email' => $email,
                    'name' => $name,
                    'company' => $company,
                    'password' => self::PASSWORD,
                ]);
            }

            $user->forceFill([
                'name' => $name,
                'password' => Hash::make(self::PASSWORD),
                'password_hash' => Hash::make(self::PASSWORD),
                'email_verified_at' => now(),
                'status' => 'active',
            ])->save();
        }
    }

    private function plans(): void
    {
        foreach ([
            ['starter', 'Starter', '1499.0000', 5, 25],
            ['growth', 'Growth', '3999.0000', 15, 100],
            ['scale', 'Scale', '8999.0000', 50, 500],
        ] as [$code, $name, $price, $users, $vendors]) {
            DB::table('plans')->updateOrInsert(
                ['code' => $code],
                [
                    'version' => 1,
                    'name' => $name,
                    'monthly_price' => $price,
                    'currency' => 'INR',
                    'features' => json_encode(['job_orders' => true, 'material_tracking' => true, 'quality' => true, 'reconciliation' => true]),
                    'limits_json' => json_encode(['internal_users' => $users, 'vendors' => $vendors]),
                    'status' => 'active',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function platformUsers(): void
    {
        foreach ([
            ['platform-admin@jobwork360.test', 'Platform Super Admin', 'super_admin'],
            ['billing-operator@jobwork360.test', 'Billing Operator', 'billing_operator'],
            ['platform-viewer@jobwork360.test', 'Platform Viewer', 'platform_viewer'],
        ] as [$email, $name, $role]) {
            $user = User::query()->where('email', $email)->first();
            if (! $user) {
                $hash = Hash::make(self::PASSWORD);
                $user = User::forceCreate([
                    'email' => $email,
                    'name' => $name,
                    'password' => $hash,
                    'password_hash' => $hash,
                    'status' => 'active',
                    'auth_version' => 1,
                ]);
            }
            $user->forceFill(['email_verified_at' => now(), 'status' => 'active'])->save();
            DB::table('platform_admins')->updateOrInsert(
                ['user_id' => $user->id],
                ['role_code' => $role, 'status' => 'active', 'revoked_at' => null, 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }
}
