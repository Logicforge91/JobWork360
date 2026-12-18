<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Jobs\Application\JobService;
use App\Modules\Notifications\Infrastructure\NotificationRepository as Repo;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NotificationAccess
{
    public function __construct(private Repo $repo, private WorkspaceAccess $workspaces, private VendorWorkspace $vendors, private SessionRegistry $sessions) {}

    public function request(Request $r, bool $vendor = false, ?string $permission = null): object
    {
        abort_unless(NotificationCatalog::enabled(), 404);
        $w = $r->attributes->get($vendor ? 'vendorWorkspace' : 'manufacturerWorkspace') ?? abort(404);
        if (! $vendor && $permission) {
            $this->permission($w, $permission);
        }

        return $w;
    }

    public function permission(object $w, string $p): void
    {
        abort_unless(JobService::can($this->workspaces->permissions($w->tenant_id, $w->membership_id), $p), 403);
    }

    public function site(object $w, $id): object
    {
        return $this->workspaces->sites($w)->first(fn ($s) => (string) $s->id === (string) $id) ?? abort(404);
    }

    public function sites(object $w): array
    {
        return $this->workspaces->sites($w)->pluck('id')->all();
    }

    public function fresh(Request $r, object $w, bool $vendor, bool $mfa = true): object
    {
        $at = (int) $r->session()->get('mfa_verified_at', 0);
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && (! $mfa || ($at > 0 && $at <= time() && time() - $at <= config('notifications.write_mfa_minutes') * 60)), 403, 'Recent MFA required.');
        $res = $vendor ? $this->vendors->resolve($r->user()->id, $w->slug, (string) $w->vendor_id) : $this->workspaces->resolve($r->user()->id, $w->slug);
        abort_unless((string) $res->membership_id === (string) $w->membership_id && (! $vendor || (string) $res->vendor_membership_id === (string) $w->vendor_membership_id), 403);

        return $res;
    }

    private function identity($tenant, $member): ?object
    {
        return DB::table('tenant_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('tenants as t', 't.id', '=', 'm.tenant_id')
            ->where('m.tenant_id', $tenant)->where('m.id', $member)->where('m.status', 'active')->whereNull('m.revoked_at')->where('u.status', 'active')
            ->whereNotNull('u.email_verified_at')->whereNotNull('u.mfa_confirmed_at')->where('t.status', 'active')
            ->first(['u.id as user_id', 'u.email', 't.slug']);
    }

    public function recipient(object $rule, object $target, $member, $vendorMember = null, bool $action = false): ?object
    {
        $info = NotificationCatalog::TRIGGERS[$rule->trigger_code] ?? null;
        if (! NotificationCatalog::enabled() || ! $info || ! NotificationCatalog::available($rule->trigger_code) || (string) $rule->site_id !== (string) $target->site_id || $info[1] !== $target->type) {
            return null;
        }
        $identity = $this->identity($rule->tenant_id, $member);
        if (! $identity) {
            return null;
        }
        if ($rule->audience === 'vendor') {
            if (! config('vendorportal.enabled') || ! $info[3] || ! $vendorMember || ! $target->published) {
                return null;
            }
            $w = $this->vendors->list($identity->user_id)->first(fn ($w) => (string) $w->tenant_id === (string) $rule->tenant_id && (string) $w->membership_id === (string) $member && (string) $w->vendor_membership_id === (string) $vendorMember && (string) $w->vendor_id === (string) $target->vendor_id);
            if (! $w) {
                return null;
            }
        } elseif ($rule->audience === 'role') {
            if (! config('team.enabled') || ! config('manufacturer.enabled') || $vendorMember || ! $rule->recipient_role_id) {
                return null;
            }
            $w = $this->workspaces->list($identity->user_id)->first(fn ($w) => (string) $w->tenant_id === (string) $rule->tenant_id && (string) $w->membership_id === (string) $member);
            if (! $w) {
                return null;
            }
            $role = $this->repo->q($rule->tenant_id, 'roles')->where('id', $rule->recipient_role_id)->where('status', 'active')->exists();
            if (! $role || ! $this->repo->q($rule->tenant_id, 'membership_roles')->where('membership_id', $member)->where('role_id', $rule->recipient_role_id)->exists()) {
                return null;
            }
            if (! $this->workspaces->sites($w)->contains(fn ($s) => (string) $s->id === (string) $rule->site_id)) {
                return null;
            }
            $perms = $this->workspaces->permissions($w->tenant_id, $w->membership_id);
            foreach (['rpt-02.listMyNotifications', $info[4]] as $p) {
                if (! JobService::can($perms, $p)) {
                    return null;
                }
            }
            if ($info[5] && ! JobService::can($perms, $info[5])) {
                return null;
            }
            if ($rule->trigger_code === 'job_approval' && $target->revision_no > 1 && ! JobService::can($perms, 'job-02.approveJobRevision')) {
                return null;
            }
            if ($action && $info[5] && in_array((string) $member, $target->excluded, true)) {
                return null;
            }
        } else {
            return null;
        }

        return (object) ['workspace' => $w, 'email' => $identity->email];
    }

    public function recipients(object $rule, object $target): array
    {
        $limit = (int) config('notifications.recipients_per_target');
        if ($rule->audience === 'vendor') {
            $rows = $this->repo->q($rule->tenant_id, 'vendor_memberships')->where('vendor_id', $target->vendor_id)->where('status', 'active')->orderBy('id')->limit($limit + 1)->get(['id', 'membership_id']);
        } else {
            // Site assignment narrows the candidate role; individual authorization is repeated below.
            $rows = $this->repo->q($rule->tenant_id, 'membership_roles')->where('role_id', $rule->recipient_role_id)
                ->whereIn('membership_id', $this->repo->q($rule->tenant_id, 'membership_sites')->where('site_id', $rule->site_id)->select('membership_id'))->orderBy('membership_id')->limit($limit + 1)->get(['membership_id']);
        }
        abort_if($rows->count() > $limit, 409, 'Recipient limit exceeded.');
        $out = [];
        foreach ($rows as $r) {
            $vm = $rule->audience === 'vendor' ? $r->id : null;
            if ($this->recipient($rule, $target, $r->membership_id, $vm, true)) {
                $out[] = ['member' => $r->membership_id, 'vendor_member' => $vm];
            }
        }

return $out;
    }

    public function own(object $w, object $message, bool $vendor): bool
    {
        if ((string) $message->recipient_id !== (string) $w->membership_id) {
            return false;
        }
        if ($vendor ? (string) $message->vendor_membership_id !== (string) $w->vendor_membership_id : $message->vendor_membership_id !== null) {
            return false;
        }
        $rule = $this->repo->rule($w->tenant_id, $message->rule_id);
        $target = $this->repo->target($w->tenant_id,$message->target_type,$message->target_id);

        return $rule && $target && (string) $message->site_id === (string) $rule->site_id && $this->recipient($rule,$target,$message->recipient_id,$message->vendor_membership_id) !== null;
    }
}
