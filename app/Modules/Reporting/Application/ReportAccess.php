<?php

namespace App\Modules\Reporting\Application;

use App\Modules\Jobs\Application\JobService;
use App\Modules\Reporting\Infrastructure\ReportRepository;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReportAccess
{
    public function __construct(private WorkspaceAccess $access, private SessionRegistry $sessions, private ReportRepository $repo) {}

    public static function enabled(): bool
    {
        return (bool) config('mis.enabled');
    }

    public function internal(Request $r, string $p): object
    {
        abort_unless(self::enabled(), 404);
        $w = $r->attributes->get('manufacturerWorkspace');
        abort_unless($w, 404);
        $this->assertPermission($w, $p);

        return $w;
    }

    public function assertPermission(object $w, string $p): void
    {
        abort_unless(self::enabled() && JobService::can($this->access->permissions($w->tenant_id, $w->membership_id), $p), 403);
    }

    public function authorizeReport(object $w, string $code, array $f): void
    {
        $info = ReportCatalog::info($code);
        $this->assertPermission($w, 'rpt-01.runReport');
        $this->assertPermission($w, $info[1]);
        $this->repo->site($w, (string) $f['site_id']);
        if (! empty($f['vendor_id'])) {
            $this->repo->vendor($w, (string) $f['vendor_id'], (string) $f['site_id']);
        }
    }

    public function fresh(Request $r, object $w): object
    {
        $at = (int) $r->session()->get('mfa_verified_at', 0);
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && $at > 0 && $at <= time() && time() - $at <= config('mis.write_mfa_minutes') * 60, 403, 'Recent MFA required.');
        $fresh = $this->access->resolve($r->user()->id, $w->slug);
        abort_unless((string) $fresh->membership_id === (string) $w->membership_id, 403);

        return $fresh;
    }

    public function scheduledOwner(object $slot): object
    {
        abort_unless(self::enabled() && config('mis.scheduler_enabled'), 409);
        $m = DB::table('tenant_memberships')->where('tenant_id', $slot->tenant_id)->where('id', $slot->membership_id)->where('status', 'active')->whereNull('revoked_at')->first() ?? abort(403);
        $u = DB::table('users')->where('id', $m->user_id)->where('status', 'active')->whereNotNull('email_verified_at')->whereNotNull('mfa_confirmed_at')->first() ?? abort(403);
        $t = DB::table('tenants')->where('id', $slot->tenant_id)->where('status', 'active')->first() ?? abort(403);
        $w = $this->access->resolve($u->id, $t->slug);
        abort_unless((string) $w->membership_id === (string) $slot->membership_id, 403);
        $this->assertPermission($w, 'rpt-05.manageSchedules');

        return $w;
    }
}
