<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class SessionRegistry
{
    public function start(Request $request, User $user): void
    {
        Auth::login($user, false);
        $request->session()->regenerate(true);
        $request->session()->forget(['mfa_passed', 'mfa_verified_at', 'mfa_setup', 'mfa_setup_time', 'recovery_display']);
        $request->session()->put(['auth_version' => $user->auth_version, 'password_at' => time()]);
        DB::table('auth_sessions')->insert(['user_id' => $user->id, 'session_hash' => $this->digest($request), 'expires_at' => now()->addHours(config('access.session_hours')), 'last_seen_at' => now()]);
    }

    public function digest(Request $request): string
    {
        return hash('sha256', $request->session()->getId());
    }

    public function valid(Request $request): bool
    {
        $u = $request->user();

        return $u && $u->status === 'active' && $request->session()->get('auth_version') === $u->auth_version && DB::table('auth_sessions')->where('user_id', $u->id)->where('session_hash', $this->digest($request))->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
    }

    public function elevate(Request $request): void
    {
        $u = $request->user();
        $old = $this->digest($request);
        $request->session()->regenerate(true);
        DB::transaction(function () use ($u, $old, $request) {
            $changed = DB::table('auth_sessions')->where('user_id', $u->id)->where('session_hash', $old)->whereNull('revoked_at')->where('expires_at', '>', now())->update(['revoked_at' => now(), 'updated_at' => now()]);
            abort_unless($changed === 1, 403);
            DB::table('auth_sessions')->insert(['user_id' => $u->id, 'session_hash' => $this->digest($request), 'expires_at' => now()->addHours(config('access.session_hours')), 'last_seen_at' => now()]);
        });
        $request->session()->forget(['mfa_setup', 'mfa_setup_time']);
        $request->session()->put(['mfa_passed' => true, 'mfa_verified_at' => time()]);
    }

    public function end(Request $request): void
    {
        if ($request->user()) {
            DB::table('auth_sessions')->where('user_id', $request->user()->id)->where('session_hash', $this->digest($request))->update(['revoked_at' => now(), 'updated_at' => now()]);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
