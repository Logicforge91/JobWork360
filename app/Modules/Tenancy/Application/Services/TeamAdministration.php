<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TeamAdministration
{
    public function __construct(private WorkspaceAccess $access, private TeamCatalogue $catalogue, private SessionRegistry $sessions) {}

    private function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    private function tenantLock(int|string $id): void
    {
        abort_unless(DB::table('tenants')->where('id', $id)->lockForUpdate()->first()?->status === 'active', 404);
    }

    private function owner(Request $r, object $w): void
    {
        $this->tenantLock($w->tenant_id);
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('team.write_mfa_minutes') * 60, 403);
        $fresh = $this->access->resolve($r->user()->id, $w->slug);
        abort_unless((string) $fresh->membership_id === (string) $w->membership_id && $this->access->permissions($w->tenant_id, $w->membership_id)->contains(TeamCatalogue::OWNER), 403);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['team' => $message]);
    }

    private function audit(object $w, int|string $actor, string $action, string $type, int|string $id, array $after = [], ?array $before = null, ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $actor, 'membership_id' => $w->membership_id, 'action_code' => $action, 'resource_type' => $type, 'resource_id' => $id, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now(), 'before_json' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR), 'after_json' => json_encode($after, JSON_THROW_ON_ERROR), 'reason' => $reason]);
    }

    /** Serializes team writes per tenant; checks the same key and payload in one transaction. */
    private function command(Request $r, object $w, string $op, array $input, callable $work): array
    {
        return DB::transaction(function () use ($r, $w, $op, $input, $work) {
            $this->owner($r, $w);
            $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
            $query = $this->q($w, 'idempotency_requests')->where('membership_id', $w->membership_id)->where('operation', $op)->where('request_key', $input['request_key']);
            if ($old = $query->lockForUpdate()->first()) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key was used with different data. Reload the form.');

                return ['id' => $old->result_id, 'replay' => true];
            }
            $result = $work();
            DB::table('idempotency_requests')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'operation' => $op, 'request_key' => $input['request_key'], 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'team', 'result_id' => $result['id'], 'expires_at' => now()->addDays(7)]);

            return $result + ['replay' => false];
        }, 3);
    }

    public function roles(object $w)
    {
        return $this->q($w, 'roles')->orderBy('name')->get();
    }

    public function sites(object $w)
    {
        return $this->q($w, 'sites')->where('status', 'active')->orderBy('name')->get();
    }

    public function ownerRoleId(object $w): ?string
    {
        $r = $this->catalogue->ownerRole($w->tenant_id);

        return $r ? (string) $r->id : null;
    }

    public function role(object $w, string $id): object
    {
        return $this->q($w, 'roles')->where('id', $id)->first() ?? abort(404);
    }

    public function roleCodes(object $w, string $id): array
    {
        return $this->q($w, 'role_permissions')->where('role_id', $id)->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->pluck('permissions.code')->all();
    }

    private function safeRole(object $w, string $id): object
    {
        $role = $this->role($w, $id);
        abort_if((string) $role->id === $this->ownerRoleId($w), 403, 'Protected administrator role cannot be delegated or edited.');
        abort_unless($role->status === 'active', 409, 'Role is not active.');
        $codes = $this->roleCodes($w, $id);
        abort_unless(in_array(TeamCatalogue::WORKSPACE, $codes, true), 409, 'Role has no workspace grant.');
        abort_if(array_diff($codes, array_merge([TeamCatalogue::WORKSPACE], $this->catalogue->assignable()->keys()->all())), 403, 'Role contains unsupported grants.');

        return $role;
    }

    private function site(object $w, string $id): void
    {
        abort_unless($this->q($w, 'sites')->where('id', $id)->where('status', 'active')->exists(), 404);
    }

    private function roleVersion(object $role, array $input): void
    {
        abort_unless((int) $role->access_version === (int) $input['version'], 409, 'Role changed. Reload the page.');
    }

    public function saveRole(Request $r, object $w, array $input, ?string $id = null): array
    {
        return $this->command($r, $w, 'team.role.save.'.($id ?? 'new'), $input, function () use ($r, $w, $input, $id) {
            $before = null;
            if ($id !== null) {
                $role = $this->safeRole($w, $id);
                $this->roleVersion($role, $input);
                $before = ['name' => $role->name, 'permissions' => $this->roleCodes($w, $id)];
            }
            $name = trim($input['name']);
            if ($name === '' || $this->q($w, 'roles')->where('name', $name)->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                $this->fail('Choose a unique role name.');
            }
            $codes = array_values(array_unique(array_merge([TeamCatalogue::WORKSPACE], $input['permissions'] ?? [])));
            abort_if(array_diff($codes, array_merge([TeamCatalogue::WORKSPACE], $this->catalogue->assignable()->keys()->all())), 422, 'Unsupported permission.');
            $this->catalogue->seed();
            if ($id === null) {
                $id = (string) DB::table('roles')->insertGetId(['tenant_id' => $w->tenant_id, 'name' => $name, 'status' => 'active']);
            } else {
                $this->q($w, 'roles')->where('id', $id)->update(['name' => $name, 'access_version' => DB::raw('access_version+1'), 'updated_at' => now()]);
                $this->q($w, 'role_permissions')->where('role_id', $id)->delete();
                $this->q($w, 'invitations')->where('role_id', $id)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
                $members = $this->q($w, 'membership_roles')->where('role_id', $id)->pluck('membership_id');
                $this->q($w, 'tenant_memberships')->whereIn('id', $members)->increment('access_version');
            }
            foreach (DB::table('permissions')->whereIn('code', $codes)->pluck('id') as $p) {
                DB::table('role_permissions')->insert(['tenant_id' => $w->tenant_id, 'role_id' => $id, 'permission_id' => $p]);
            }
            $this->audit($w, $r->user()->id, 'team.role.saved', 'role', $id, ['name' => $name, 'permissions' => $codes], $before, $input['reason']);

            return ['id' => $id];
        });
    }

    public function retireRole(Request $r, object $w, string $id, array $input): array
    {
        return $this->command($r, $w, 'team.role.retire.'.$id, $input, function () use ($r, $w, $id, $input) {
            $role = $this->safeRole($w, $id);
            $this->roleVersion($role, $input);
            abort_if($this->q($w, 'membership_roles')->where('role_id', $id)->exists(), 409, 'Reassign every member before retiring a role.');
            $this->q($w, 'roles')->where('id', $id)->update(['status' => 'retired', 'access_version' => DB::raw('access_version+1'), 'updated_at' => now()]);
            $this->q($w, 'invitations')->where('role_id', $id)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            $this->audit($w, $r->user()->id, 'team.role.retired', 'role', $id, ['status' => 'retired'], ['status' => 'active'], $input['reason']);

            return ['id' => $id];
        });
    }

    public function members(object $w, ?string $search = null)
    {
        return DB::table('tenant_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.tenant_id', $w->tenant_id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_memberships as v')->whereColumn('v.tenant_id', 'm.tenant_id')->whereColumn('v.membership_id', 'm.id'))
            ->when($search, fn ($q) => $q->where(fn ($x) => $x->where('u.name', 'like', '%'.$search.'%')->orWhere('u.email', 'like', '%'.$search.'%')))
            ->select('m.id', 'm.status', 'm.access_version', 'u.name', 'u.email')->orderBy('m.id')->paginate(20)->withQueryString();
    }

    public function member(object $w, string $id): object
    {
        $m = DB::table('tenant_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.tenant_id', $w->tenant_id)->where('m.id', $id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_memberships as v')->whereColumn('v.tenant_id', 'm.tenant_id')->whereColumn('v.membership_id', 'm.id'))->select('m.*', 'u.name', 'u.email')->first();

        return $m ?? abort(404);
    }

    public function memberRoles(object $w, string $id): array
    {
        return $this->q($w, 'membership_roles')->where('membership_id', $id)->pluck('role_id')->map(fn ($v) => (string) $v)->all();
    }

    public function memberSites(object $w, string $id): array
    {
        return $this->q($w, 'membership_sites')->where('membership_id', $id)->pluck('site_id')->map(fn ($v) => (string) $v)->all();
    }

    public function updateMember(Request $r, object $w, string $id, array $input): array
    {
        return $this->command($r, $w, 'team.member.update.'.$id, $input, function () use ($r, $w, $id, $input) {
            $m = $this->member($w, $id);
            $oldRoles = $this->memberRoles($w, $id);
            abort_if((string) $id === (string) $w->membership_id || in_array($this->ownerRoleId($w), $oldRoles, true), 403, 'Protected owner cannot be modified in the UI.');
            abort_unless(! $m->revoked_at && in_array($m->status, ['active', 'suspended'], true), 409, 'Membership state requires a reviewed recovery process.');
            abort_unless((int) $m->access_version === (int) $input['version'], 409, 'Member changed. Reload the page.');
            foreach ($input['role_ids'] as $role) {
                $this->safeRole($w, (string) $role);
            }
            foreach ($input['site_ids'] as $site) {
                $this->site($w, (string) $site);
            }
            $before = ['status' => $m->status, 'roles' => $oldRoles, 'sites' => $this->memberSites($w, $id)];
            $this->q($w, 'membership_roles')->where('membership_id', $id)->delete();
            $this->q($w, 'membership_sites')->where('membership_id', $id)->delete();
            foreach (array_unique($input['role_ids']) as $role) {
                DB::table('membership_roles')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $id, 'role_id' => $role]);
            }
            foreach (array_unique($input['site_ids']) as $site) {
                DB::table('membership_sites')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $id, 'site_id' => $site]);
            }
            $this->q($w, 'tenant_memberships')->where('id', $id)->update(['status' => $input['status'], 'access_version' => DB::raw('access_version+1'), 'updated_at' => now()]);
            $this->audit($w, $r->user()->id, 'team.member.updated', 'membership', $id, ['status' => $input['status'], 'roles' => $input['role_ids'], 'sites' => $input['site_ids']], $before, $input['reason']);

            return ['id' => $id];
        });
    }

    public function invitations(object $w)
    {
        return $this->q($w, 'invitations')->select('id', 'email', 'role_id', 'site_id', 'expires_at', 'accepted_at', 'revoked_at', 'created_at')->orderByDesc('id')->paginate(20);
    }

    public function invite(Request $r, object $w, array $input): array
    {
        return $this->command($r, $w, 'team.invite.create', $input, function () use ($r, $w, $input) {
            $this->safeRole($w, (string) $input['role_id']);
            $this->site($w, (string) $input['site_id']);
            $email = strtolower(trim($input['email']));
            $existing = User::where('email', $email)->first();
            abort_if($existing && $this->q($w, 'tenant_memberships')->where('user_id', $existing->id)->exists(), 409, 'Membership already exists; use team management.');
            abort_if($this->q($w, 'invitations')->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists(), 409, 'An active invitation already exists.');
            $token = bin2hex(random_bytes(32));
            $id = DB::table('invitations')->insertGetId(['tenant_id' => $w->tenant_id, 'email' => $email, 'token_hash' => hash('sha256', $token), 'role_id' => $input['role_id'], 'site_id' => $input['site_id'], 'invited_by' => $w->membership_id, 'expires_at' => now()->addHours(config('team.invitation_hours'))]);
            $this->audit($w, $r->user()->id, 'team.invitation.created', 'invitation', $id, ['role_id' => $input['role_id'], 'site_id' => $input['site_id']], null, $input['reason']);

            return ['id' => $id, 'token' => $token, 'email' => $email];
        });
    }

    public function changeInvite(Request $r, object $w, string $id, array $input, bool $resend): array
    {
        return $this->command($r, $w, 'team.invite.'.($resend ? 'resend' : 'revoke').'.'.$id, $input, function () use ($r, $w, $id, $input, $resend) {
            $row = $this->q($w, 'invitations')->where('id', $id)->first() ?? abort(404);
            abort_if($row->accepted_at || $row->revoked_at, 409, 'Invitation is already closed.');
            $result = ['id' => $id];
            $values = ['updated_at' => now()];
            if ($resend) {
                $this->safeRole($w, (string) $row->role_id);
                $this->site($w, (string) $row->site_id);
                abort_if($this->q($w, 'invitations')->where('email', $row->email)->where('id', '!=', $id)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists(), 409, 'Another active invitation exists.');
                $token = bin2hex(random_bytes(32));
                $values += ['token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(config('team.invitation_hours'))];
                $result += ['token' => $token, 'email' => $row->email];
            } else {
                $values['revoked_at'] = now();
            }
            $this->q($w, 'invitations')->where('id', $id)->update($values);
            $this->audit($w, $r->user()->id, $resend ? 'team.invitation.rotated' : 'team.invitation.revoked', 'invitation', $id, [], null, $input['reason']);

            return $result;
        });
    }

    public function deliver(object $w, array $result): string
    {
        if ($result['replay']) {
            return 'Request already recorded. Use Resend to issue a new link if necessary.';
        }
        if (! isset($result['token'])) {
            return 'Changes saved.';
        }
        // Never reveal the raw token in admin screens, audit rows, logs or flash data.
        if (config('mail.default') !== 'smtp') {
            return 'Invitation saved; SMTP is not configured. Configure it and resend.';
        }
        $url = route('team.invite.show', ['tenantSlug' => $w->slug, 'token' => $result['token']]);
        try {
            Mail::raw('You were invited to a JobWork360 workspace. Open this single-use link within '.config('team.invitation_hours')." hours. Sign in, verify email and complete MFA before accepting.\n$url\nIgnore if unexpected.", fn ($m) => $m->to($result['email'])->subject('JobWork360 workspace invitation'));
        } catch (\Throwable $e) {
            return 'Invitation saved; email delivery could not be confirmed. Use Resend after checking SMTP.';
        }

        return 'Invitation saved and submitted to the mail transport.';
    }

    public function invitation(string $slug, string $token): object
    {
        return DB::table('invitations as i')->join('tenants as t', 't.id', '=', 'i.tenant_id')->where('t.slug', $slug)->where('t.status', 'active')->where('i.token_hash', hash('sha256', $token))->whereNull('i.accepted_at')->whereNull('i.revoked_at')->where('i.expires_at', '>', now())->select('i.*', 't.slug', 't.legal_name')->first() ?? abort(404, 'Invitation unavailable. Ask your workspace administrator for a new invitation.');
    }

    public function createInvitedIdentity(string $slug, string $token, array $input): User
    {
        $candidate = $this->invitation($slug, $token);

        return DB::transaction(function () use ($slug, $token, $input, $candidate) {
            $this->tenantLock($candidate->tenant_id);
            $row = $this->invitation($slug, $token);
            $this->safeRole($row, (string) $row->role_id);
            $this->site($row, (string) $row->site_id);
            if (User::where('email', $row->email)->exists()) {
                $this->fail('Sign in with the invited email or use password recovery.');
            }

            return User::forceCreate(['email' => $row->email, 'name' => $input['name'], 'password_hash' => Hash::make($input['password']), 'status' => 'active', 'auth_version' => 1]);
        }, 3);
    }

    public function accept(Request $r, string $slug, string $token): void
    {
        $candidate = $this->invitation($slug, $token);
        DB::transaction(function () use ($r, $slug, $token, $candidate) {
            $this->tenantLock($candidate->tenant_id);
            $row = $this->invitation($slug, $token);
            $u = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->sessions->valid($r) && $u->status === 'active' && $u->auth_version === $r->user()->auth_version && $u->email_verified_at && $u->mfa_confirmed_at && $r->session()->get('mfa_passed') && strcasecmp($u->email, $row->email) === 0, 403);
            $inviter = $this->q($row, 'tenant_memberships')->where('id', $row->invited_by)->where('status', 'active')->whereNull('revoked_at')->first();
            abort_unless($inviter && $this->access->permissions($row->tenant_id, $inviter->id)->contains(TeamCatalogue::OWNER), 409, 'Invitation issuer no longer has access.');
            $this->safeRole($row, (string) $row->role_id);
            $this->site($row, (string) $row->site_id);
            abort_if($this->q($row, 'tenant_memberships')->where('user_id', $u->id)->exists(), 409, 'Membership already exists.');
            $id = DB::table('tenant_memberships')->insertGetId(['tenant_id' => $row->tenant_id, 'user_id' => $u->id, 'status' => 'active', 'activated_at' => now()]);
            DB::table('membership_roles')->insert(['tenant_id' => $row->tenant_id, 'membership_id' => $id, 'role_id' => $row->role_id]);
            DB::table('membership_sites')->insert(['tenant_id' => $row->tenant_id, 'membership_id' => $id, 'site_id' => $row->site_id]);
            $this->q($row, 'invitations')->where('id', $row->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            $row->membership_id = $id;
            $this->audit($row, $u->id, 'team.invitation.accepted', 'invitation', $row->id, ['membership_id' => $id]);
        }, 3);
    }
}
