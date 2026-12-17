<?php

namespace App\Modules\Reconciliation\Infrastructure;

use App\Modules\Jobs\Infrastructure\JobRepository;
use Illuminate\Support\Facades\DB;

final class ReconciliationRepository
{
    public function __construct(private JobRepository $jobs) {}

    public function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    public function jobs(object $w)
    {
        return $this->jobs->orders($w);
    }

    public function job(object $w, string $id): object
    {
        return $this->jobs->order($w, $id);
    }

    public function revision(object $w, object $job): object
    {
        return $this->jobs->revision($w, $job);
    }

    public function lines(object $w, object $revision)
    {
        return $this->jobs->lines($w, $revision);
    }

    public function dispatches(object $w, object $job)
    {
        return $this->q($w, 'dispatches')->where('job_id', $job->id);
    }

    public function allocations(object $w, object $job)
    {
        return $this->q($w, 'dispatch_allocations')->whereIn('dispatch_id', $this->dispatches($w, $job)->where('status', 'posted')->whereIn('id', $this->q($w, 'managed_dispatch_workflows')->select('dispatch_id'))->select('id'));
    }

    public function allocation(object $w, object $job, string $id): object
    {
        return $this->allocations($w, $job)->where('id', $id)->first() ?? abort(404);
    }

    public function discrepancies(object $w, object $job)
    {
        return $this->q($w, 'discrepancies')->where('job_id', $job->id);
    }

    public function actions(object $w, object $job)
    {
        return $this->q($w, 'managed_reconciliation_actions')->where('job_id', $job->id);
    }

    public function closures(object $w, object $job)
    {
        return $this->q($w, 'managed_job_closure_requests')->where('job_id', $job->id);
    }

    public function receipts(object $w, object $job)
    {
        return $this->q($w, 'material_receipts')->where('job_id', $job->id);
    }

    public function receiptLines(object $w, object $job, object $a)
    {
        return $this->q($w, 'receipt_lines')->where('dispatch_allocation_id', $a->id)->whereIn('receipt_id', $this->receipts($w, $job)->where('status', 'posted')->select('id'));
    }

    public function vendorJobs(object $w)
    {
        return $this->q($w, 'job_orders')->where('vendor_id', $w->vendor_id)->whereIn('id', $this->q($w, 'managed_job_workflows')->select('job_id'))->whereIn('status', ['approved', 'accepted', 'in_progress', 'partially_received', 'completed', 'closed']);
    }
}
