<?php

namespace App\Modules\Reporting\Infrastructure;

use App\Modules\Jobs\Infrastructure\JobRepository;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Support\Facades\DB;

final class ReportRepository
{
    public function __construct(private JobRepository $jobs, private WorkspaceAccess $access) {}

    public function q(object $w, string $t)
    {
        return DB::table($t)->where('tenant_id', $w->tenant_id);
    }

    public function sites(object $w)
    {
        return $this->access->sites($w);
    }

    public function site(object $w, string $id): object
    {
        return $this->sites($w)->first(fn ($s) => (string) $s->id === $id) ?? abort(404);
    }

    public function vendors(object $w, ?string $site = null)
    {
        $q = $this->jobs->orders($w);
        if ($site !== null) {
            $q->where('site_id', $site);
        }

        return $this->q($w, 'vendors')->whereIn('id', $q->select('vendor_id'));
    }

    public function vendor(object $w, string $id, string $site): object
    {
        return $this->vendors($w, $site)->where('id', $id)->first() ?? abort(404);
    }

    public function jobs(object $w, array $f, bool $vendor = false)
    {
        $q = $vendor ? $this->q($w, 'job_orders')->where('vendor_id', $w->vendor_id)->whereIn('id', $this->q($w, 'managed_job_workflows')->select('job_id'))->whereIn('status', ['approved', 'released', 'accepted', 'in_progress', 'partially_received', 'completed', 'closed']) : $this->jobs->orders($w)->where('site_id', $f['site_id']);
        if (! $vendor && ! empty($f['vendor_id'])) {
            $q->where('vendor_id', $f['vendor_id']);
        }

        return $q;
    }

    public function cohort(object $w, array $f, bool $vendor = false)
    {
        return $this->jobs($w, $f, $vendor)->where('created_at', '>=', $f['from'].' 00:00:00')->where('created_at', '<', (new \DateTimeImmutable($f['to']))->modify('+1 day')->format('Y-m-d').' 00:00:00');
    }

    public function approvedRevision(object $w, object $j): ?object
    {
        return $this->q($w, 'job_revisions')->where('job_id', $j->id)->where('status', 'approved')->whereNotNull('approved_at')->orderByDesc('revision_no')->first();
    }

    public function closure(object $w, object $j): array
    {
        $m = $this->q($w, 'managed_job_closure_requests')->where('job_id', $j->id)->where('status', 'approved')->whereNotNull('closure_id')->limit(2)->get();
        abort_unless($j->status === 'closed' && $m->count() === 1, 409, 'Missing reviewed closure.');
        $m = $m->first();
        $r = $this->q($w, 'job_closures')->where('id', $m->closure_id)->where('job_id', $j->id)->where('decision', 'closed')->first() ?? abort(409);
        $s = json_decode($r->snapshot_json, true, 512, JSON_THROW_ON_ERROR);
        abort_unless($s == json_decode($m->snapshot, true, 512, JSON_THROW_ON_ERROR) && ($s['blockers'] ?? null) === [] && (string) $s['job_id'] === (string) $j->id && isset($s['allocations'],$s['lines']), 409, 'Closure snapshot inconsistent.');

        return $s;
    }

    public function bounded($q)
    {
        $cap = (int) config('mis.max_rows');
        $rows = $q->limit($cap + 1)->get();
        abort_if($rows->count() > $cap, 409, 'Report exceeds pilot row capacity. Narrow the filters.');

        return $rows;
    }

    public function inventory(object $w, array $f)
    {
        $locations = $this->q($w, 'stock_locations')->where('site_id', $f['site_id'])->where('bucket', 'warehouse_available')->whereNotNull('warehouse_id')->whereNull('vendor_id')->where('status', 'active');

        return $this->q($w, 'stock_balances')->whereIn('location_id', $locations->select('id'))->where('quantity', '>', 0)->orderBy('id');
    }

    public function receiptLines(object $w, array $f)
    {
        $receipts = $this->q($w, 'material_receipts')->whereIn('job_id', $this->jobs($w, $f)->select('id'))->where('status', 'posted')->whereIn('id', $this->q($w, 'managed_receipt_workflows')->select('receipt_id'))->whereBetween('received_on', [$f['from'], $f['to']]);

        return $this->q($w, 'receipt_lines')->whereIn('receipt_id', $receipts->select('id'))->orderBy('id');
    }

    public function costEstimates(object $w, array $f)
    {
        return $this->q($w, 'managed_mis_cost_estimates')->whereIn('job_id', $this->jobs($w, $f)->select('id'));
    }

    public function filters(object $w)
    {
        return $this->q($w, 'saved_report_filters')->where('membership_id', $w->membership_id)->where('report_code', 'like', 'mis.%');
    }

    public function schedules(object $w)
    {
        return $this->q($w, 'managed_mis_schedules')->where('membership_id', $w->membership_id);
    }

    public function runs(object $w)
    {
        return $this->q($w, 'managed_mis_runs')->where('membership_id', $w->membership_id);
    }
}
