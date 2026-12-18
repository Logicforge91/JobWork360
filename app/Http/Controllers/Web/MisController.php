<?php

namespace App\Http\Controllers\Web;

use App\Modules\Billing\Application\DecimalMoney as M;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Reporting\Application\ReportAccess;
use App\Modules\Reporting\Application\ReportCatalog;
use App\Modules\Reporting\Application\ReportExports;
use App\Modules\Reporting\Application\ReportService;
use App\Modules\Reporting\Application\ReportWorkflow;
use App\Modules\Reporting\Infrastructure\ReportRepository as Repo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MisController
{
    public function __construct(private ReportAccess $access, private ReportService $service, private ReportWorkflow $workflow, private ReportExports $exports, private Repo $repo) {}

    private function w(Request $r, string $p = 'rpt-01.runReport'): object
    {
        return $this->access->internal($r, $p);
    }

    private function view(Request $r, object $w, string $name, array $data = [])
    {
        $grants = $r->attributes->get('manufacturerGrants');
        $can = fn ($p) => JobService::can($grants, $p);

        return response()->view('mis.'.$name, $data + ['workspace' => $w, 'grants' => $grants, 'can' => $can, 'scope' => [$w->slug]])->header('Cache-Control', 'no-store');
    }

    private function id(Request $r, string $name = 'id'): string
    {
        return (string) $r->route($name);
    }

    private function code(Request $r): string
    {
        return $this->id($r, 'code');
    }

    private function params(Request $r, string $code): array
    {
        return $this->service->filters($code, $r->only(['site_id', 'vendor_id', 'from', 'to']));
    }

    private function nameRule(): array
    {
        return ['name' => 'required|string|max:120'];
    }

    private function reason(): array
    {
        return ['reason' => 'required|string|max:500', 'confirm' => 'accepted'];
    }

    private function canExport(object $w): void
    {
        $this->access->assertPermission($w, 'rpt-04.createExport');
        $this->access->assertPermission($w, 'rpt-04.downloadExport');
    }

    public function index(Request $r)
    {
        $w = $this->w($r, 'rpt-01.getDashboard');
        $grants = $r->attributes->get('manufacturerGrants');
        $catalog = [];
        foreach (ReportCatalog::REPORTS as $code => $info) {
            if (ReportCatalog::available($code) && JobService::can($grants, 'rpt-01.runReport') && JobService::can($grants, $info[1])) {
                $catalog[$code] = $info;
            }
        }

        return $this->view($r, $w, 'index', compact('catalog') + ['sites' => $this->repo->sites($w)]);
    }

    public function report(Request $r)
    {
        $w = $this->w($r);
        $code = $this->code($r);
        $info = ReportCatalog::info($code);
        $this->access->assertPermission($w, $info[1]);
        $sites = $this->repo->sites($w);
        $report = null;
        $f = ['site_id' => '', 'vendor_id' => '', 'from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()] + [];
        $f = array_replace($f, $r->only(array_keys($f)));
        if ($r->filled('site_id')) {
            $f = $this->params($r, $code);
            $report = $this->service->run($w, $code, $f);
        }
        $vendors = $info[3] ? $this->repo->vendors($w, isset($f['site_id']) && $f['site_id'] !== '' ? (string) $f['site_id'] : null)->orderBy('display_name')->limit(500)->get() : collect();

        return $this->view($r, $w, 'report', compact('code', 'info', 'sites', 'vendors', 'f', 'report'));
    }

    public function export(Request $r)
    {
        $w = $this->w($r);
        $this->canExport($w);
        $code = $this->code($r);
        $report = $this->service->run($w, $code, $this->params($r, $code));

        return $this->exports->download($report, $this->id($r, 'format'));
    }

    public function filters(Request $r)
    {
        $w = $this->w($r, 'rpt-01.listSavedFilters');
        $items = $this->repo->filters($w)->orderByDesc('id')->paginate(25);

        return $this->view($r, $w, 'filters', compact('items'));
    }

    public function saveFilter(Request $r)
    {
        $w = $this->w($r);
        $code = $this->code($r);
        $f = $this->params($r, $code);
        $i = $r->validate($this->nameRule());
        $this->workflow->saveFilter($r, $w, $code, $f, $i['name']);

        return redirect()->route('mis.report', ['tenantSlug' => $w->slug, 'code' => $code] + $f)->with('status', 'Private filter saved.');
    }

    public function loadFilter(Request $r)
    {
        $w = $this->w($r);
        $data = $this->workflow->filter($w, $this->id($r));

        return redirect()->route('mis.report', ['tenantSlug' => $w->slug, 'code' => $data['code']] + $data['f']);
    }

    public function deleteFilter(Request $r)
    {
        $w = $this->w($r, 'rpt-01.updateSavedFilter');
        $this->workflow->deleteFilter($r, $w, $this->id($r));

        return redirect()->route('mis.filters', $w->slug)->with('status', 'Private filter removed.');
    }

    public function schedules(Request $r)
    {
        $w = $this->w($r, 'rpt-05.manageSchedules');
        $items = $this->repo->schedules($w)->orderByDesc('id')->paginate(25, ['*'], 'schedules');
        $runs = $this->repo->runs($w)->orderByDesc('id')->paginate(25, ['*'], 'runs');

        return $this->view($r, $w, 'schedules', compact('items', 'runs'));
    }

    public function createSchedule(Request $r)
    {
        $w = $this->w($r);
        $code = $this->code($r);
        $f = $this->params($r, $code);
        $i = $r->validate($this->nameRule() + ['cadence' => 'required|in:daily,weekly', 'lookback_days' => 'required|integer|min:1|max:366']);
        $this->workflow->createSchedule($r, $w, $code, $f, $i);

        return redirect()->route('mis.schedules', $w->slug)->with('status', 'Schedule created.');
    }

    public function updateSchedule(Request $r)
    {
        $w = $this->w($r, 'rpt-05.manageSchedules');
        $i = $r->validate(['status' => 'required|in:active,paused,retired', 'version' => 'required|integer|min:1|max:4294967295']);
        $this->workflow->updateSchedule($r, $w, $this->id($r), $i);

        return redirect()->route('mis.schedules', $w->slug)->with('status', 'Schedule updated.');
    }

    public function runPage(Request $r)
    {
        $w = $this->w($r);
        $report = $this->workflow->runSnapshot($w, $this->id($r));

        return $this->view($r, $w, 'run', compact('report') + ['runId' => $this->id($r)]);
    }

    public function runExport(Request $r)
    {
        $w = $this->w($r);
        $this->canExport($w);

        return $this->exports->download($this->workflow->runSnapshot($w, $this->id($r)), $this->id($r, 'format'));
    }

    public function costs(Request $r)
    {
        $w = $this->w($r);
        $this->access->assertPermission($w, 'rpt-05.finance');
        ReportCatalog::info('margin');
        $sites = $this->repo->sites($w);
        $siteId = $r->validate(['site_id' => ['nullable', JobService::ID]])['site_id'] ?? null;
        $items = null;
        $jobs = collect();
        if ($siteId) {
            $f = ['site_id' => (string) $siteId];
            $this->access->authorizeReport($w, 'margin', $f);
            $items = $this->repo->costEstimates($w, $f)->orderByDesc('id')->paginate(25)->withQueryString();
            $jobs = $this->repo->jobs($w, $f)->where('status', 'closed')->orderByDesc('id')->limit(100)->get();
        }

        return $this->view($r, $w, 'costs', compact('sites', 'siteId', 'items', 'jobs'));
    }

    public function proposeCost(Request $r)
    {
        $w = $this->w($r);
        $i = $r->validate($this->reason() + ['site_id' => ['required', JobService::ID], 'job_id' => ['required', JobService::ID], 'revenue_net' => ['required', 'regex:'.M::AMOUNT], 'other_cost_net' => ['required', 'regex:'.M::AMOUNT]]);
        $this->workflow->proposeCost($r, $w, $i);

        return redirect()->route('mis.costs', ['tenantSlug' => $w->slug, 'site_id' => $i['site_id']])->with('status', 'Estimate proposed.');
    }

    public function reviewCost(Request $r)
    {
        $w = $this->w($r);
        $i = $r->validate($this->reason() + ['site_id' => ['required', JobService::ID], 'version' => 'required|integer|min:1|max:4294967295', 'decision' => 'required|in:approve,reject']);
        $this->workflow->reviewCost($r, $w, $this->id($r), $i);

        return redirect()->route('mis.costs', ['tenantSlug' => $w->slug, 'site_id' => $i['site_id']])->with('status', 'Estimate reviewed.');
    }

    public function vendor(Request $r)
    {
        abort_unless(ReportAccess::enabled() && ReportCatalog::available('vendors'), 404);
        $w = $r->attributes->get('vendorWorkspace');
        abort_unless($w, 404);
        $f = ['from' => $r->query('from', now()->subDays(29)->toDateString()), 'to' => $r->query('to', now()->toDateString())];
        $report = $this->service->run($w, 'vendors', $f, true);

        return response()->view('mis.vendor', ['workspace' => $w, 'report' => $report])->header('Cache-Control', 'no-store');
    }

    public function platform()
    {
        abort_unless(ReportAccess::enabled(), 404);
        $data = DB::transaction(function () {
            $today = now();
            $tenants = DB::table('tenants')->selectRaw('status, COUNT(*) AS total')->groupBy('status')->orderBy('status')->get();
            $subs = DB::table('subscriptions as s')->join('tenants as t', 't.id', '=', 's.tenant_id')->where('t.status', 'active')->whereIn('s.status', ['active', 'trial'])->where('s.start_at', '<=', $today)->where('s.end_at', '>', $today)->selectRaw('s.status, COUNT(DISTINCT s.tenant_id) AS tenants')->groupBy('s.status')->get();
            $plans = DB::table('plans')->selectRaw('status, COUNT(*) AS total')->groupBy('status')->get();
            $new = DB::table('tenants')->where('created_at', '>=', $today->copy()->subDays(29)->startOfDay())->count();

            return compact('tenants', 'subs', 'plans', 'new');
        });

        return response()->view('mis.platform', $data)->header('Cache-Control', 'no-store');
    }
}
