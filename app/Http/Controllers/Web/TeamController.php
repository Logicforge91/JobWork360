<?php

namespace App\Http\Controllers\Web;

use App\Modules\Tenancy\Application\Services\AccountSecurity;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\TeamAdministration;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class TeamController
{
    public function __construct(private TeamAdministration $service, private TeamCatalogue $catalogue, private WorkspaceAccess $access) {}

    private function w(Request $r): object
    {
        return $r->attributes->get('teamWorkspace');
    }

    private function page(Request $r, string $name, array $data = [])
    {
        $grants = $r->attributes->get('teamGrants');

        return view('team.'.$name, $data + [
            'workspace' => $this->w($r),
            'grants' => $grants,
            'owner' => $grants->contains(TeamCatalogue::OWNER),
            'groups' => $this->catalogue->groups(),
        ]);
    }

    private function base(): array
    {
        return ['request_key' => 'required|uuid', 'reason' => 'required|string|min:3|max:500'];
    }

    private function roleRules(bool $edit): array
    {
        return $this->base() + ['name' => 'required|string|max:160', 'permissions' => 'nullable|array|max:300', 'permissions.*' => ['string', 'distinct', Rule::in($this->catalogue->assignable()->keys()->all())]] + ($edit ? ['version' => 'required|integer|min:1|max:4294967295'] : []);
    }

    private function ids(): array
    {
        return ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/D', function ($a, $v, $fail) {
            if (strlen($v) === 20 && strcmp($v, '18446744073709551615') > 0) {
                $fail('Invalid identifier.');
            }
        }];
    }

    public function overview(Request $r)
    {
        return $this->page($r, 'overview', ['sites' => $this->access->sites($this->w($r))]);
    }

    public function roles(Request $r)
    {
        return $this->page($r, 'roles', ['roles' => $this->service->roles($this->w($r)), 'ownerId' => $this->service->ownerRoleId($this->w($r))]);
    }

    public function createRole(Request $r)
    {
        return $this->page($r, 'role', ['role' => null, 'codes' => [], 'ownerId' => $this->service->ownerRoleId($this->w($r))]);
    }

    public function showRole(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r);

        return $this->page($r, 'role', ['role' => $this->service->role($w, $id), 'codes' => $this->service->roleCodes($w, $id), 'ownerId' => $this->service->ownerRoleId($w)]);
    }

    public function storeRole(Request $r)
    {
        $w = $this->w($r);
        $result = $this->service->saveRole($r, $w, $r->validate($this->roleRules(false)));

        return redirect()->route('team.roles.show', ['tenantSlug' => $w->slug, 'id' => $result['id']])->with('status', 'Role saved.');
    }

    public function updateRole(Request $r, string $tenantSlug, string $id)
    {
        $this->service->saveRole($r, $this->w($r), $r->validate($this->roleRules(true)), $id);

        return back()->with('status', 'Role updated; outstanding invitations for this role were revoked.');
    }

    public function retireRole(Request $r, string $tenantSlug, string $id)
    {
        $this->service->retireRole($r, $this->w($r), $id, $r->validate($this->base() + ['version' => 'required|integer|min:1']));

        return back()->with('status', 'Role retired.');
    }

    public function members(Request $r)
    {
        $search = $r->validate(['search' => 'nullable|string|max:120'])['search'] ?? null;

        return $this->page($r, 'members', ['items' => $this->service->members($this->w($r), $search), 'search' => $search]);
    }

    private function choices(object $w): array
    {
        $owner = $this->service->ownerRoleId($w);

        return ['roles' => $this->service->roles($w)->filter(fn ($x) => $x->status === 'active' && (string) $x->id !== $owner && ! array_diff($this->service->roleCodes($w, (string) $x->id), array_merge([TeamCatalogue::WORKSPACE], $this->catalogue->assignable()->keys()->all()))), 'sites' => $this->service->sites($w)];
    }

    public function member(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r);

        return $this->page($r, 'member', $this->choices($w) + ['member' => $this->service->member($w, $id), 'roleIds' => $this->service->memberRoles($w, $id), 'siteIds' => $this->service->memberSites($w, $id), 'ownerId' => $this->service->ownerRoleId($w)]);
    }

    public function updateMember(Request $r, string $tenantSlug, string $id)
    {
        $this->service->updateMember($r, $this->w($r), $id, $r->validate($this->base() + ['version' => 'required|integer|min:1', 'status' => 'required|in:'.implode(',', array_keys(config('reference.team.member_statuses'))), 'role_ids' => 'required|array|min:1|max:30', 'role_ids.*' => array_merge($this->ids(), ['distinct']), 'site_ids' => 'required|array|min:1|max:50', 'site_ids.*' => array_merge($this->ids(), ['distinct'])]));

        return back()->with('status', 'Membership and site grants updated.');
    }

    public function invitations(Request $r)
    {
        return $this->page($r, 'invitations', $this->choices($this->w($r)) + ['items' => $this->service->invitations($this->w($r))]);
    }

    public function invite(Request $r)
    {
        $w = $this->w($r);
        $result = $this->service->invite($r, $w, $r->validate($this->base() + ['email' => 'required|email:rfc|max:255', 'role_id' => $this->ids(), 'site_id' => $this->ids()]));

        return back()->with('status', $this->service->deliver($w, $result));
    }

    public function resend(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r);

        return back()->with('status', $this->service->deliver($w, $this->service->changeInvite($r, $w, $id, $r->validate($this->base()), true)));
    }

    public function revoke(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r);
        $this->service->changeInvite($r, $w, $id, $r->validate($this->base()), false);

        return back()->with('status', 'Invitation revoked.');
    }

    public function audit(Request $r)
    {
        $items = DB::table('audit_events')->where('tenant_id', $this->w($r)->tenant_id)->where('action_code', 'like', 'team.%')->select('id', 'actor_user_id', 'action_code', 'resource_type', 'resource_id', 'occurred_at', 'reason')->orderByDesc('id')->paginate(30);

        return $this->page($r, 'audit', ['items' => $items]);
    }

    public function invitation(Request $r, string $tenantSlug, string $token)
    {
        abort_unless(config('team.enabled'), 404);
        $row = $this->service->invitation($tenantSlug, $token);

        return response()->view('team.accept', ['invitation' => $row, 'token' => $token, 'verified' => $r->user() && app(SessionRegistry::class)->valid($r) && $r->user()->email_verified_at && $r->user()->mfa_confirmed_at && $r->session()->get('mfa_passed')])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function createIdentity(Request $r, string $tenantSlug, string $token)
    {
        abort_unless(config('team.enabled'), 404);
        $input = $r->validate(['name' => 'required|string|max:160', 'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed', function ($a, $v, $fail) {
            if (strlen($v) > 72) {
                $fail('Use a password no longer than 72 bytes.');
            }
        }], 'consent' => 'accepted']);
        try {
            $u = $this->service->createInvitedIdentity($tenantSlug, $token, $input);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                throw ValidationException::withMessages(['name' => 'Identity could not be created. Sign in or request password recovery.']);
            } throw $e;
        }
        app(SessionRegistry::class)->start($r, $u);
        try {
            app(AccountSecurity::class)->sendVerification($u);
        } catch (TransportExceptionInterface) { /* user can request another link */
        }

        return redirect()->route('verification.notice')->with('status', 'Verify your email and complete MFA, then reopen the original invitation to accept the workspace.');
    }

    public function accept(Request $r, string $tenantSlug, string $token)
    {
        abort_unless(config('team.enabled'), 404);
        $this->service->accept($r, $tenantSlug, $token);

        return redirect()->route('team.overview', ['tenantSlug' => $tenantSlug])->with('status', 'Workspace invitation accepted.');
    }
}
