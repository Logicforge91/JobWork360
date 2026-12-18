<?php

namespace App\Http\Controllers\Web;

use App\Modules\Jobs\Application\JobService;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class IntegrationController
{
    public function __construct(private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    private function w(Request $r): object
    {
        abort_unless(config('integrations.enabled'), 404);
        $w = $r->attributes->get('manufacturerWorkspace') ?? abort(404);
        $g = $this->access->permissions($w->tenant_id, $w->membership_id);
        abort_unless(JobService::can($g, 'api-01.manage'), 403);

        return $w;
    }

    private function fresh(Request $r): void
    {
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= 900, 403, 'Complete MFA again.');
    }

    public function index(Request $r)
    {
        $w = $this->w($r);
        $g = $this->access->permissions($w->tenant_id, $w->membership_id);
        $tokens = DB::table('managed_api_credentials as c')->join('personal_access_tokens as t', 't.id', '=', 'c.token_id')->where('c.tenant_id', $w->tenant_id)->where('c.membership_id', $w->membership_id)->where('t.expires_at', '>', now())->select('t.id', 't.name', 't.abilities', 't.expires_at')->orderByDesc('t.id')->paginate(30);

        return view('integrations.index', compact('w', 'g', 'tokens'));
    }

    public function create(Request $r)
    {
        $w = $this->w($r);
        $this->fresh($r);
        $i = $r->validate(['name' => 'required|string|max:80', 'ability' => 'required|in:read,ingest']);
        $g = $this->access->permissions($w->tenant_id, $w->membership_id);
        abort_unless($g->contains('tenant.api-01.'.$i['ability']) || $g->contains(JobService::OWNER), 403);
        abort_if(DB::table('managed_api_credentials as c')->join('personal_access_tokens as t', 't.id', '=', 'c.token_id')->where('c.tenant_id', $w->tenant_id)->where('c.membership_id', $w->membership_id)->where('t.expires_at', '>', now())->count() >= config('integrations.max_tokens'), 409, 'Token limit reached.');
        $token = $r->user()->createToken($i['name'], [$i['ability']], now()->addHours(config('integrations.token_hours')));
        DB::table('managed_api_credentials')->insert(['token_id' => $token->accessToken->id, 'tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'auth_version' => $r->user()->auth_version, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('plain_token', $token->plainTextToken)->with('status', 'Token created. Copy it now; it will not be shown again.');
    }

    public function revoke(Request $r, string $id)
    {
        $w = $this->w($r);
        $this->fresh($r);
        $changed = DB::table('managed_api_credentials as c')->join('personal_access_tokens as t', 't.id', '=', 'c.token_id')->where('c.tenant_id', $w->tenant_id)->where('c.membership_id', $w->membership_id)->where('t.id',$id)->delete();
        abort_unless($changed,404);

        return back()->with('status','Token revoked.');
    }
}
