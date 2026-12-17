<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Tenancy\Infrastructure\Models\User;
use App\Modules\Tenancy\Infrastructure\Models\VendorPortalInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class VendorOnboarding
{
    private function lock($tenant): void
    {
        abort_unless(DB::table('tenants')->where('id', $tenant)->lockForUpdate()->first()?->status === 'active', 404);
    }

    private function owner($tenant, $membership): bool
    {
        $m = DB::table('tenant_memberships')->where('tenant_id', $tenant)->where('id', $membership)->where('status', 'active')->whereNull('revoked_at')->first();

        return $m && DB::table('users')->where('id', $m->user_id)->where('status', 'active')->exists() && ! DB::table('vendor_memberships')->where('tenant_id', $tenant)->where('membership_id', $membership)->exists() && app(WorkspaceAccess::class)->permissions($tenant, $membership)->contains(TeamCatalogue::OWNER);
    }

    private function check(Request $r, object $w): void
    {
        $this->lock($w->tenant_id);
        abort_unless(app(SessionRegistry::class)->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('vendorportal.write_mfa_minutes') * 60, 403);
        $fresh = app(WorkspaceAccess::class)->resolve($r->user()->id, $w->slug);
        abort_unless((string) $fresh->membership_id === (string) $w->membership_id && $this->owner($w->tenant_id, $w->membership_id), 403);
    }

    private function audit($tenant, $actor, $member, string $action, string $type, $id): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $tenant, 'actor_user_id' => $actor, 'membership_id' => $member, 'action_code' => $action, 'resource_type' => $type, 'resource_id' => $id, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    public function vendors(object $w)
    {
        return DB::table('vendors')->where('tenant_id', $w->tenant_id)->select('id', 'code', 'display_name', 'status')->orderBy('display_name')->paginate(20);
    }

    public function vendor(object $w, string $id): object
    {
        return DB::table('vendors')->where('tenant_id', $w->tenant_id)->where('id', $id)->first(['id', 'code', 'legal_name', 'display_name', 'status']) ?? abort(404);
    }

    public function contacts(object $w, string $id)
    {
        return DB::table('vendor_contacts')->where('tenant_id', $w->tenant_id)->where('vendor_id', $id)->orderBy('name')->paginate(20);
    }

    public function invitations(object $w, string $id)
    {
        return DB::table('vendor_portal_invitations as i')->join('vendor_contacts as c', fn ($j) => $j->on('c.id', '=', 'i.contact_id')->on('c.tenant_id', '=', 'i.tenant_id')->on('c.vendor_id', '=', 'i.vendor_id'))->where('i.tenant_id', $w->tenant_id)->where('i.vendor_id', $id)->select('i.id', 'c.email', 'i.expires_at', 'i.accepted_at', 'i.revoked_at')->orderByDesc('i.id')->limit(30)->get();
    }

    public function reports(object $w)
    {
        return DB::table('vendor_receipt_reports as r')
            ->join('dispatch_allocations as a', fn ($j) => $j->on('a.id', '=', 'r.dispatch_allocation_id')->on('a.tenant_id', '=', 'r.tenant_id'))
            ->join('dispatches as d', fn ($j) => $j->on('d.id', '=', 'a.dispatch_id')->on('d.tenant_id', '=', 'a.tenant_id'))
            ->join('job_orders as j', fn ($j) => $j->on('j.id', '=', 'd.job_id')->on('j.tenant_id', '=', 'd.tenant_id'))
            ->join('vendors as v', fn ($j) => $j->on('v.id', '=', 'j.vendor_id')->on('v.tenant_id', '=', 'j.tenant_id'))
            ->join('uoms as u', fn ($j) => $j->on('u.id', '=', 'r.uom_id')->on('u.tenant_id', '=', 'r.tenant_id'))
            ->where('r.tenant_id', $w->tenant_id)->whereIn('j.site_id', app(WorkspaceAccess::class)->sites($w)->pluck('id'))
            ->select('r.id', 'r.expected_qty', 'r.reported_qty', 'r.reason', 'r.status', 'r.created_at', 'u.code as unit', 'v.display_name', 'd.id as dispatch_id', 'a.id as allocation_id')->orderByDesc('r.id')->paginate(20);
    }

    public function create(Request $r, object $w, array $input): string
    {
        return DB::transaction(function () use ($r, $w, $input) {
            $this->check($r, $w);
            $input['code'] = strtoupper($input['code']);
            abort_if(DB::table('vendors')->where('tenant_id', $w->tenant_id)->where('code', $input['code'])->exists(), 409, 'Vendor code already exists.');
            $id = DB::table('vendors')->insertGetId(['tenant_id' => $w->tenant_id, 'code' => $input['code'], 'legal_name' => $input['legal_name'], 'display_name' => $input['display_name']]);
            $this->audit($w->tenant_id, $r->user()->id, $w->membership_id, 'vendor.created', 'vendor', $id);

            return (string) $id;
        }, 3);
    }

    public function invite(Request $r, object $w, string $vendor, array $input): string
    {
        $result = DB::transaction(function () use ($r, $w, $vendor, $input) {
            $this->check($r, $w);
            abort_unless($this->vendor($w, $vendor)->status === 'active', 409);
            $email = strtolower(trim($input['email']));
            abort_if(DB::table('tenant_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.tenant_id', $w->tenant_id)->where('u.email', $email)->exists(), 409, 'An existing tenant membership cannot be converted or shared.');
            $c = DB::table('vendor_contacts')->where('tenant_id', $w->tenant_id)->where('vendor_id', $vendor)->where('email', $email)->first();
            abort_if($c && $c->status !== 'active', 409, 'Contact is disabled.');
            $contact = $c?->id ?? DB::table('vendor_contacts')->insertGetId(['tenant_id' => $w->tenant_id, 'vendor_id' => $vendor, 'name' => $input['name'], 'email' => $email, 'phone' => $input['phone'] ?? null]);
            DB::table('vendor_portal_invitations')->where('tenant_id', $w->tenant_id)->where('contact_id', $contact)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            $token = bin2hex(random_bytes(32));
            $id = VendorPortalInvitation::forceCreate(['tenant_id' => $w->tenant_id, 'vendor_id' => $vendor, 'contact_id' => $contact, 'invited_by' => $w->membership_id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(config('vendorportal.invitation_hours')), 'created_at' => now(), 'updated_at' => now()])->getKey();
            $this->audit($w->tenant_id, $r->user()->id, $w->membership_id, 'vendor.invited', 'vendor_invitation', $id);

            return compact('email', 'token');
        }, 3);
        try {
            $url = route('vendor.join.show', [$w->slug, $result['token']]);
            Mail::raw("JobWork360 vendor invitation (expires in 48 hours). Open this link and verify your account:\n".$url, fn ($m) => $m->to($result['email'])->subject('JobWork360 vendor invitation'));
        } catch (\Throwable $e) {
            return 'Invitation saved; email delivery failed. Submit the same contact again to rotate and resend.';
        }

        return 'Invitation created and handed to the configured mail transport.';
    }

    public function revoke(Request $r, object $w, string $vendor, string $id): void
    {
        DB::transaction(function () use ($r, $w, $vendor, $id) {
            $this->check($r, $w);
            $q = DB::table('vendor_portal_invitations')->where('tenant_id', $w->tenant_id)->where('vendor_id', $vendor)->where('id', $id)->whereNull('accepted_at')->whereNull('revoked_at');
            abort_unless($q->update(['revoked_at' => now(), 'updated_at' => now()]) === 1, 404);
            $this->audit($w->tenant_id, $r->user()->id, $w->membership_id, 'vendor.invitation.revoked', 'vendor_invitation', $id);
        }, 3);
    }

    public function disable(Request $r, object $w, string $vendor, string $contact): void
    {
        DB::transaction(function () use ($r, $w, $vendor, $contact) {
            $this->check($r, $w);
            $q = DB::table('vendor_contacts')->where('tenant_id', $w->tenant_id)->where('vendor_id', $vendor)->where('id', $contact)->where('status', 'active');
            abort_unless($q->update(['status' => 'inactive', 'updated_at' => now()]) === 1, 404);
            DB::table('vendor_memberships')->where('tenant_id', $w->tenant_id)->where('vendor_id', $vendor)->where('contact_id', $contact)->update(['status' => 'inactive', 'updated_at' => now()]);
            DB::table('vendor_portal_invitations')->where('tenant_id', $w->tenant_id)->where('contact_id', $contact)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            $this->audit($w->tenant_id, $r->user()->id, $w->membership_id, 'vendor.contact.disabled', 'vendor_contact', $contact);
        }, 3);
    }

    public function invitation(string $slug, string $token): object
    {
        $row = DB::table('vendor_portal_invitations as i')->join('tenants as t', 't.id', '=', 'i.tenant_id')->join('vendors as v', fn ($j) => $j->on('v.id', '=', 'i.vendor_id')->on('v.tenant_id', '=', 'i.tenant_id'))->join('vendor_contacts as c', fn ($j) => $j->on('c.id', '=', 'i.contact_id')->on('c.vendor_id', '=', 'i.vendor_id')->on('c.tenant_id', '=', 'i.tenant_id'))->where('t.slug', $slug)->where('t.status', 'active')->where('v.status', 'active')->where('c.status', 'active')->where('i.token_hash', hash('sha256', $token))->whereNull('i.accepted_at')->whereNull('i.revoked_at')->where('i.expires_at', '>', now())->first(['i.id', 'i.tenant_id', 'i.vendor_id', 'i.contact_id', 'i.invited_by', 'c.email', 'v.display_name', 't.slug', 't.legal_name']) ?? abort(404);
        abort_unless($this->owner($row->tenant_id, $row->invited_by), 404);

        return $row;
    }

    public function identity(string $slug, string $token, array $input): User
    {
        $candidate = $this->invitation($slug, $token);

        return DB::transaction(function () use ($slug, $token, $input, $candidate) {
            $this->lock($candidate->tenant_id);
            $i = $this->invitation($slug, $token);
            abort_if(User::where('email', $i->email)->exists(), 409, 'Sign in with the invited email or use password recovery.');

            return User::forceCreate(['email' => $i->email, 'name' => $input['name'], 'password_hash' => Hash::make($input['password']), 'status' => 'active', 'auth_version' => 1]);
        }, 3);
    }

    public function accept(Request $r, string $slug, string $token): string
    {
        $candidate = $this->invitation($slug, $token);

        return DB::transaction(function () use ($r, $slug, $token, $candidate) {
            $this->lock($candidate->tenant_id);
            $i = $this->invitation($slug, $token);
            $u = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(SessionRegistry::class)->valid($r) && $u->status === 'active' && $u->auth_version === $r->user()->auth_version && $u->email_verified_at && $u->mfa_confirmed_at && $r->session()->get('mfa_passed') && strcasecmp($u->email, $i->email) === 0, 403);
            abort_if(DB::table('tenant_memberships')->where('tenant_id', $i->tenant_id)->where('user_id', $u->id)->exists(), 409, 'Membership already exists.');
            $m = DB::table('tenant_memberships')->insertGetId(['tenant_id' => $i->tenant_id, 'user_id' => $u->id, 'status' => 'active', 'activated_at' => now()]);
            $id = DB::table('vendor_memberships')->insertGetId(['tenant_id' => $i->tenant_id, 'vendor_id' => $i->vendor_id, 'membership_id' => $m, 'contact_id' => $i->contact_id, 'status' => 'active']);
            DB::table('vendor_portal_invitations')->where('tenant_id', $i->tenant_id)->where('id', $i->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            $this->audit($i->tenant_id, $u->id, $m, 'vendor.invitation.accepted', 'vendor_membership', $id);

            return (string) $i->vendor_id;
        }, 3);
    }
}
