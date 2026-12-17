<?php

namespace Database\Seeders;

use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class AdminSeeder extends Seeder
{
    private const EMAIL = 'platform-admin@jobwork360.test';
    private const PASSWORD = 'JobWork360-Fake-2026!';
    private const MFA_SECRET = 'JBSWY3DPEHPK3PXP';
    private const RECOVERY_CODE = '0123456789abcdef0123456789abcdef';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Demo admin is local/testing only.');
        }

        $user = User::query()->where('email', self::EMAIL)->first();
        $hash = Hash::make(self::PASSWORD);

        if (! $user) {
            $user = User::forceCreate([
                'email' => self::EMAIL,
                'name' => 'JobWork360 Platform Admin',
                'password' => $hash,
                'password_hash' => $hash,
                'email_verified_at' => now(),
                'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET),
                'mfa_confirmed_at' => now(),
                'mfa_last_step' => null,
                'status' => 'active',
                'auth_version' => 1,
            ]);
        } else {
            $user->forceFill([
                'name' => 'JobWork360 Platform Admin',
                'password' => $hash,
                'password_hash' => $hash,
                'email_verified_at' => now(),
                'mfa_ciphertext' => Crypt::encryptString(self::MFA_SECRET),
                'mfa_confirmed_at' => now(),
                'mfa_last_step' => null,
                'status' => 'active',
            ])->save();
        }

        DB::table('platform_admins')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'role_code' => 'super_admin',
                'status' => 'active',
                'revoked_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => hash('sha256', self::RECOVERY_CODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
