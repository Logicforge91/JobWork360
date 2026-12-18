<?php

namespace App\Http\Controllers\Web;

use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Reconciliation\Application\ReconciliationService as S;
use App\Modules\Reconciliation\Infrastructure\ReconciliationRepository as Repo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReconciliationController
{
    public function __construct(private S $service, private Repo $repo) {}

    private function page(Request $r, string $v, array $data = [])
    {
        return view('reconciliation.'.$v, $data + ['workspace' => $r->attributes->get('manufacturerWorkspace'), 'grants' => $r->attributes->get('manufacturerGrants')]);
    }

    private function version(): array
    {
        return ['version' => 'required|integer|min:1|max:4294967295'];
    }

    private function reason(): array
    {
        return ['reason' => 'required|string|max:500', 'confirm' => 'accepted'];
    }

    private function done(object $w, string $id, string $message)
    {
        return redirect()->route('reconciliation.show', [$w->slug, $id])->with('status', $message);
    }

    private function read(Request $r): object
    {
        return $this->service->authorize($r, 'rec-03.getJobReconciliation');
    }

    public function index(Request $r)
    {
        $w = $this->read($r);
        $i = $r->validate(['status' => 'nullable|in:accepted,in_progress,partially_received,completed,closed', 'vendor_id' => ['nullable', S::ID], 'job_id' => ['nullable', S::ID]]);
        $q = $this->repo->jobs($w)->whereIn('status', ['accepted', 'in_progress', 'partially_received', 'completed', 'closed']);
        foreach ($i as $key => $val) {
            if ($val !== null) {
                $q->where($key === 'job_id' ? 'id' : $key, $val);
            }
        }
        $items = $q->orderByDesc('id')->paginate(25)->withQueryString();
        $counts = [];
        foreach (['accepted', 'in_progress', 'partially_received', 'completed', 'closed'] as $s) {
            $counts[$s] = $this->repo->jobs($w)->where('status', $s)->count();
        }

        return $this->page($r, 'index', compact('items', 'counts'));
    }

    public function show(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->read($r);
        $data = DB::transaction(function () use ($w, $id) {
            $job = $this->repo->job($w, $id);
            $report = $this->service->report($w, $job);
            $hash = $this->service->snapshotHash($report);
            $actions = $this->repo->actions($w, $job)->orderByDesc('id')->get();
            $cases = $this->repo->discrepancies($w, $job)->orderByDesc('id')->get();
            $closures = $this->repo->closures($w, $job)->orderByDesc('id')->get();
            $lastClosure = $this->repo->q($w, 'job_closures')->where('job_id', $job->id)->orderByDesc('id')->first();

            return compact('job', 'report', 'hash', 'actions', 'cases', 'closures', 'lastClosure');
        });

        return $this->page($r, 'show', $data);
    }

    public function printClosure(Request $r, string $tenantSlug, string $id, string $closure)
    {
        $w = $this->read($r);
        $job = $this->repo->job($w, $id);
        $record = $this->repo->q($w, 'job_closures')->where('job_id', $job->id)->where('id', $closure)->where('decision', 'closed')->first() ?? abort(404);
        $snapshot = json_decode($record->snapshot_json, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(isset($snapshot['allocations'],$snapshot['lines'],$snapshot['job_id']), 409, 'Unsupported historical closure format.');

        return response()->view('reconciliation.closure-print', compact('record', 'snapshot', 'job'))->header('Cache-Control', 'no-store');
    }

    public function export(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->read($r);
        $report = DB::transaction(fn () => $this->service->report($w, $this->repo->job($w, $id)));
        $cols = ['allocation_id', 'line_id', 'dispatch_id', 'batch_id', 'unit', 'sku', 'lot', 'issued', 'transit', 'vendor', 'received', 'accepted', 'rejected', 'qc_hold', 'reject_hold', 'rework_hold', 'pre_terminal', 'process_loss', 'vendor_scrap', 'qc_scrap'];

        return response()->streamDownload(function () use ($cols, $report) {
            $fh = fopen('php://output', 'w');
            fputcsv($fh, $cols, ',', '"', '');
            foreach ($report['allocations'] as $row) {
                $values = [];
                foreach ($cols as $c) {
                    $v = (string) $row[$c];
                    if (in_array($c, ['unit', 'sku', 'lot'], true) && preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $v)) {
                        $v = "'".$v;
                    }$values[] = $v;
                }fputcsv($fh, $values, ',', '"', '');
            }
            fclose($fh);
        }, 'job-'.$id.'-reconciliation.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function propose(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->read($r);
        $i = $r->validate($this->reason() + ['job_version' => 'required|integer|min:1|max:4294967295', 'allocation_id' => ['required', S::ID], 'discrepancy_id' => ['nullable', S::ID], 'action' => 'required|in:'.implode(',', S::ACTIONS), 'quantity' => ['required', 'regex:'.Q::PATTERN]]);
        $this->service->propose($r, $w, $id, $i);

        return $this->done($w, $id, 'Proposal recorded; no stock moved.');
    }

    public function review(Request $r, string $tenantSlug, string $id, string $action)
    {
        $w = $this->read($r);
        $this->service->review($r, $w, $id, $action, $r->validate($this->version() + $this->reason() + ['decision' => 'required|in:approve,reject,withdraw']));

        return $this->done($w, $id, 'Reconciliation action reviewed.');
    }

    public function requestClosure(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->read($r);
        $this->service->requestClosure($r, $w, $id, $r->validate($this->reason() + ['job_version' => 'required|integer|min:1|max:4294967295', 'snapshot_hash' => ['required', 'regex:/^[a-f0-9]{64}$/D']]));

        return $this->done($w, $id, 'Closure requested; independent approval required.');
    }

    public function reviewClosure(Request $r, string $tenantSlug, string $id, string $closure)
    {
        $w = $this->read($r);
        $this->service->reviewClosure($r, $w, $id, $closure, $r->validate($this->version() + $this->reason() + ['decision' => 'required|in:approve,reject,withdraw']));

        return $this->done($w, $id, 'Closure decision recorded.');
    }

    public function vendorStatus(Request $r)
    {
        abort_unless(S::enabled(), 404);
        $w = $r->attributes->get('vendorWorkspace');
        $items = $this->repo->vendorJobs($w)->orderByDesc('id')->paginate(25);
        $details = [];
        foreach ($items as $job) {
            $allocs = $this->repo->allocations($w, $job)->select('id');
            $vendorLocations = $this->repo->q($w, 'stock_locations')->where('vendor_id', $w->vendor_id)->where('bucket', 'vendor')->select('id');
            $details[$job->id] = $this->repo->q($w, 'custody_balances')->whereIn('dispatch_allocation_id', $allocs)->whereIn('location_id', $vendorLocations)->where('base_quantity', '>', 0)->count();
        }

        return view('reconciliation.vendor', compact('items', 'details') + [
            'workspace' => $w,
            'scope' => [$w->slug, $w->vendor_id],
        ]);
    }
}
