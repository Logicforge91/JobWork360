<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class PlatformDemoPlanSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Demo plans are local/testing only.');
        }
        foreach ([['demo_starter', 'Demo Starter', '999.0000', 3, 10], ['demo_professional', 'Demo Professional', '2499.0000', 10, 50], ['demo_enterprise', 'Demo Enterprise', '5999.0000', 50, 200]] as [$code,$name,$price,$users,$vendors]) {
            DB::table('plans')->insertOrIgnore(['code' => $code, 'version' => 1, 'name' => $name, 'monthly_price' => $price, 'currency' => 'INR', 'features' => json_encode(['job_orders' => true, 'material_tracking' => true]), 'limits_json' => json_encode(['internal_users' => $users, 'vendors' => $vendors]), 'status' => 'active']);
        }
    }
}
