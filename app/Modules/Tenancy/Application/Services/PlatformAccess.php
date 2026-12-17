<?php

namespace App\Modules\Tenancy\Application\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PlatformAccess
{
    public function grants(int|string $userId, bool $lock = false): Collection
    {
        $query = DB::table('platform_admins')->where('user_id', $userId)
            ->where('status', 'active')->whereNull('revoked_at');
        if ($lock) {
            $query->lockForUpdate();
        }
        $roles = config('platform.roles', []);

        return $query->pluck('role_code')->flatMap(fn ($role) => $roles[$role] ?? [])->unique()->values();
    }

    public function assert(Request $request, string $permission, bool $lock = false): void
    {
        abort_unless(config('platform.enabled') && config('access.enabled'), 404);
        $user = $request->user();
        abort_unless($user && $user->status === 'active' && $user->email_verified_at && $user->mfa_confirmed_at && $request->session()->get('mfa_passed') === true, 403);
        if ($lock) {
            // Lock order: user, registry session, grants, target tenant/plan.
            $fresh = DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            abort_unless($fresh && $fresh->status === 'active' && $fresh->email_verified_at && $fresh->mfa_confirmed_at && (int) $fresh->auth_version === $user->auth_version, 403);
            $session = DB::table('auth_sessions')->where('user_id', $user->id)
                ->where('session_hash', hash('sha256', $request->session()->getId()))
                ->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($session && $request->session()->get('auth_version') === $user->auth_version, 403);
        } else {
            abort_unless(app(SessionRegistry::class)->valid($request), 403);
        }
        abort_unless($this->grants($user->id, $lock)->contains($permission), 403);
        if (! in_array($permission, ['read', 'audit.read'], true)) {
            $at = (int) $request->session()->get('mfa_verified_at', 0);
            abort_unless($at > 0 && $at <= time() && time() - $at <= config('platform.write_mfa_minutes') * 60, 403, 'Recent MFA required. Sign out and sign in again.');
        }
    }
}
