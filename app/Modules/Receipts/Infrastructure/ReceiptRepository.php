<?php

namespace App\Modules\Receipts\Infrastructure;

use App\Modules\Jobs\Infrastructure\JobRepository;
use Illuminate\Support\Facades\DB;

final class ReceiptRepository
{
    public function __construct(private JobRepository $jobs) {}

    public function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    public function jobIds(object $w, bool $vendor = false)
    {
        return $vendor ? $this->q($w, 'job_orders')->where('vendor_id', $w->vendor_id)->whereIn('id', $this->q($w, 'managed_job_workflows')->select('job_id'))->select('id') : $this->jobs->orders($w)->select('id');
    }

    public function requests(object $w, bool $vendor = false)
    {
        return $this->q($w, 'return_requests')->whereIn('job_id', $this->jobIds($w, $vendor))->whereIn('id', $this->q($w, 'managed_return_requests')->select('return_request_id'));
    }

    public function request(object $w, string $id, bool $vendor = false): object
    {
        return $this->requests($w, $vendor)->where('id', $id)->first() ?? abort(404);
    }

    public function receipts(object $w)
    {
        return $this->q($w, 'material_receipts')->whereIn('job_id', $this->jobIds($w))->whereIn('id', $this->q($w, 'managed_receipt_workflows')->select('receipt_id'));
    }

    public function receipt(object $w, string $id): object
    {
        return $this->receipts($w)->where('id', $id)->first() ?? abort(404);
    }

    public function line(object $w, object $r): object
    {
        return $this->q($w, 'receipt_lines')->where('receipt_id', $r->id)->first() ?? abort(409, 'Missing receipt line.');
    }

    public function allocations(object $w, bool $vendor = false)
    {
        return $this->q($w, 'dispatch_allocations')->whereIn('dispatch_id', $this->q($w, 'dispatches')->where('status', 'posted')->whereIn('job_id', $this->jobIds($w, $vendor))->whereIn('id', $this->q($w, 'managed_dispatch_workflows')->select('dispatch_id'))->select('id'));
    }

    public function allocation(object $w, string $id, bool $vendor = false): object
    {
        return $this->allocations($w, $vendor)->where('id', $id)->first() ?? abort(404);
    }

    public function postedQty(object $w, $request)
    {
        return $this->q($w, 'receipt_lines')->where('return_request_id', $request)->whereIn('receipt_id', $this->q($w, 'material_receipts')->where('status', 'posted')->select('id'))->sum('base_quantity');
    }

    public function templates(object $w)
    {
        return $this->q($w, 'qc_templates')->whereIn('id', $this->q($w, 'managed_qc_templates')->select('template_id'));
    }

    public function inspection(object $w, object $line): ?object
    {
        return $this->q($w, 'qc_inspections')->where('receipt_line_id', $line->id)->first();
    }

    public function result(object $w, object $inspection): ?object
    {
        return $this->q($w, 'managed_qc_results')->where('inspection_id', $inspection->id)->first();
    }

    public function disposition(object $w, object $line): ?object
    {
        return $this->q($w, 'qc_dispositions')->where('receipt_line_id', $line->id)->first();
    }

    public function rejection(object $w, object $disposition): ?object
    {
        return $this->q($w, 'qc_rejections')->where('disposition_id', $disposition->id)->first();
    }

    public function actions(object $w, object $rejection)
    {
        return $this->q($w, 'rework_orders')->where('rejection_id', $rejection->id)->whereIn('id', $this->q($w, 'managed_qc_actions')->select('rework_id'));
    }
}
