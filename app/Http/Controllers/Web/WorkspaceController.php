<?php

namespace App\Http\Controllers\Web;

use App\Core\Tenancy\TenantContext;
use App\Modules\Tenancy\Application\Services\PlatformAccess;
use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WorkspaceController
{
    public function index(Request $r, WorkspaceAccess $access)
    {
        return view('auth.workspaces', ['workspaces' => $access->list($r->user()->id), 'vendorWorkspaces' => config('vendorportal.enabled') ? app(VendorWorkspace::class)->list($r->user()->id) : collect(), 'platformAccess' => config('platform.enabled') && app(PlatformAccess::class)->grants($r->user()->id)->contains('read')]);
    }

    public function show(Request $r, string $tenantSlug, WorkspaceAccess $access, TenantContext $context)
    {
        if (config('manufacturer.enabled') && config('team.enabled')) {
            return redirect()->route('manufacturer.dashboard', ['tenantSlug' => $tenantSlug]);
        }
        if (config('team.enabled')) {
            return redirect()->route('team.overview', ['tenantSlug' => $tenantSlug]);
        }
        $workspace = $access->resolve($r->user()->id, $tenantSlug);
        $context->establish((string) $workspace->tenant_id);

        return view('auth.workspace', ['workspace' => $workspace, 'sites' => $access->sites($workspace)]);
    }

    public function sessions(Request $r)
    {
        $sessions = DB::table('auth_sessions')->where('user_id', $r->user()->id)->whereNull('revoked_at')->where('expires_at', '>', now())->select('id', 'created_at', 'expires_at', 'session_hash')->get();

        return view('auth.sessions', ['sessions' => $sessions, 'current' => hash('sha256', $r->session()->getId())]);
    }

    public function revoke(Request $r, string $id)
    {
        $changed = DB::table('auth_sessions')->where('user_id', $r->user()->id)->where('id', $id)->where('session_hash', '!=', hash('sha256', $r->session()->getId()))->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        abort_unless($changed === 1, 404);

        return back()->with('status', 'Session revoked.');
    }
}
