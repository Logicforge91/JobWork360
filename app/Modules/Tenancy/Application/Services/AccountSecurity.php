<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Tenancy\Domain\Totp;
use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

final class AccountSecurity
{
    private function mail(string $email, string $subject, string $message): void
    {
        Mail::raw($message, fn ($m) => $m->to($email)->subject($subject));
    }

    public function sendVerification(User $user): void
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => hash('sha256', $user->email)]);
        $this->mail($user->email, 'Verify your JobWork360 email', "Sign in and confirm your email using this link (expires in one hour):\n$url\nIgnore this message if you did not register.");
    }

    public function sendReset(string $email): void
    {
        $user = User::where('email', $email)->where('status', 'active')->first();
        if (! $user) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($user, $token) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                return;
            }
            DB::table('password_reset_tokens')->where('user_id', $user->id)->whereNull('consumed_at')->update(['consumed_at' => now(), 'updated_at' => now()]);
            DB::table('password_reset_tokens')->insert(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30)]);
        });
        $this->mail($user->email, 'Reset your JobWork360 password', "Use the following single-use link (expires in 30 minutes):\n".route('password.reset', ['token' => $token])."\nIgnore this message if you did not request a reset.");
    }

    public function reset(string $token, string $password): void
    {
        $digest = hash('sha256', $token);
        $candidate = DB::table('password_reset_tokens')->where('token_hash', $digest)->first();
        if (! $candidate) {
            $this->invalidReset();
        }
        DB::transaction(function () use ($candidate, $digest, $password) {
            $user = User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
            $row = DB::table('password_reset_tokens')->where('token_hash', $digest)->where('user_id', $user->id)->whereNull('consumed_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $row || $user->status !== 'active') {
                $this->invalidReset();
            }
            $user->forceFill(['password_hash' => Hash::make($password), 'auth_version' => $user->auth_version + 1])->save();
            DB::table('password_reset_tokens')->where('user_id', $user->id)->whereNull('consumed_at')->update(['consumed_at' => now(), 'updated_at' => now()]);
            DB::table('auth_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        });
    }

    private function invalidReset(): never
    {
        throw ValidationException::withMessages(['password' => 'This reset link is invalid or expired. Request a new one.']);
    }

    public function enroll(User $actor, string $secret, string $code): array
    {
        return DB::transaction(function () use ($actor, $secret, $code) {
            $u = $this->locked($actor);
            if ($u->mfa_confirmed_at || ! $u->email_verified_at) {
                abort(409);
            }
            $step = Totp::match($secret, $code);
            if ($step === null) {
                $this->invalidMfa();
            }
            $u->forceFill(['mfa_ciphertext' => Crypt::encryptString($secret), 'mfa_confirmed_at' => now(), 'mfa_last_step' => $step])->save();
            $codes = [];
            DB::table('mfa_recovery_codes')->where('user_id', $u->id)->delete();
            for ($i = 0; $i < 8; $i++) {
                $code = bin2hex(random_bytes(16));
                $codes[] = $code;
                DB::table('mfa_recovery_codes')->insert(['user_id' => $u->id, 'code_hash' => hash('sha256', $code), 'created_at' => now(), 'updated_at' => now()]);
            }

            return $codes;
        });
    }

    public function verify(User $actor, string $code): void
    {
        DB::transaction(function () use ($actor, $code) {
            $u = $this->locked($actor);
            if (! $u->mfa_confirmed_at || ! $u->email_verified_at) {
                abort(403);
            }
            if (preg_match('/^[a-f0-9]{32}$/D', strtolower($code))) {
                $changed = DB::table('mfa_recovery_codes')->where('user_id', $u->id)->where('code_hash', hash('sha256', strtolower($code)))->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);
                if ($changed === 1) {
                    return;
                }
            } else {
                $step = Totp::match(Crypt::decryptString($u->mfa_ciphertext), $code, $u->mfa_last_step === null ? null : (int) $u->mfa_last_step);
                if ($step !== null) {
                    $u->forceFill(['mfa_last_step' => $step])->save();

                    return;
                }
            }
            $this->invalidMfa();
        });
    }

    private function locked(User $actor): User
    {
        $u = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
        abort_unless($u->status === 'active' && $u->auth_version === $actor->auth_version, 403);

        return $u;
    }

    private function invalidMfa(): never
    {
        throw ValidationException::withMessages(['code' => 'The code is invalid, expired or already used.']);
    }
}
