<?php

namespace App\Modules\Dispatch\Infrastructure;

use App\Modules\Jobs\Infrastructure\JobRepository;
use Illuminate\Support\Facades\DB;

final class DispatchRepository
{
    public function __construct(private JobRepository $jobs) {}

    public function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    public function dispatches(object $w)
    {
        return $this->q($w, 'dispatches')->whereIn('job_id', $this->jobs->orders($w)->select('id'))->whereIn('id', $this->q($w, 'managed_dispatch_workflows')->select('dispatch_id'));
    }

    public function get(object $w, string $id): object
    {
        return $this->dispatches($w)->where('id', $id)->first() ?? abort(404);
    }

    public function allocations(object $w, object $d)
    {
        return $this->q($w, 'dispatch_allocations')->where('dispatch_id', $d->id)->orderBy('id');
    }

    public function usedReservations(object $w)
    {
        return $this->q($w, 'dispatch_allocations')->whereIn('dispatch_id', $this->q($w, 'dispatches')->whereIn('status', ['draft', 'posted'])->select('id'))->whereNotNull('reservation_id')->select('reservation_id');
    }

    public function available(object $w, object $d)
    {
        return $this->q($w, 'stock_reservations')->where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->whereIn('job_revision_line_id', $this->q($w, 'job_revision_lines')->where('revision_id', $d->revision_id)->select('id'))->whereIn('balance_id', $this->q($w, 'stock_balances')->whereIn('location_id', $this->q($w, 'stock_locations')->where('warehouse_id', $d->warehouse_id)->where('status', 'active')->where('bucket', 'warehouse_available')->select('id'))->select('id'))->whereNotIn('id', $this->usedReservations($w));
    }

    public function number(object $w, object $d): ?object
    {
        return $d->document_number_id ? $this->q($w, 'document_numbers')->where('id', $d->document_number_id)->first() : null;
    }

    public function reports(object $w, object $d)
    {
        return $this->q($w, 'vendor_receipt_reports')->whereIn('dispatch_allocation_id', $this->allocations($w, $d)->select('id'));
    }

    public function custody(object $w, object $d)
    {
        return $this->q($w, 'custody_balances')->whereIn('dispatch_allocation_id', $this->allocations($w, $d)->select('id'));
    }

    public function discrepancies(object $w, object $d)
    {
        return $this->q($w, 'discrepancies')->whereIn('dispatch_allocation_id', $this->allocations($w, $d)->select('id'));
    }
}
