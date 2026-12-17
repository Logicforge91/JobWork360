<?php

namespace App\Modules\Jobs\Infrastructure;

use App\Modules\Inventory\Infrastructure\InventoryRepository;
use Illuminate\Support\Facades\DB;

final class JobRepository
{
    public function __construct(private InventoryRepository $inventory) {}

    public function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    public function orders(object $w)
    {
        return $this->q($w, 'job_orders')->whereIn('site_id', $this->inventory->sites($w))->whereIn('id', $this->q($w, 'managed_job_workflows')->select('job_id'));
    }

    public function order(object $w, string $id): object
    {
        return $this->orders($w)->where('id', $id)->first() ?? abort(404);
    }

    public function revision(object $w, object $job): object
    {
        return $this->q($w, 'job_revisions')->where('job_id', $job->id)->orderByDesc('revision_no')->first() ?? abort(409, 'Missing revision.');
    }

    public function lines(object $w, object $rev)
    {
        return $this->q($w, 'job_revision_lines')->where('revision_id', $rev->id)->orderBy('id')->get();
    }

    public function reservations(object $w, object $rev)
    {
        return $this->q($w, 'stock_reservations')->whereIn('job_revision_line_id', $this->q($w, 'job_revision_lines')->where('revision_id', $rev->id)->select('id'));
    }

    public function balances(object $w, object $job)
    {
        return $this->inventory->balances($w)->whereIn('location_id', $this->inventory->physical($w)->where('site_id', $job->site_id)->where('status', 'active')->select('id'));
    }

    public function choices(object $w): array
    {
        return ['sites' => DB::table('sites')->where('tenant_id', $w->tenant_id)->whereIn('id', $this->inventory->sites($w))->get(), 'vendors' => $this->inventory->choices($w, 'vendors'), 'processes' => $this->inventory->choices($w, 'processes'), 'materials' => $this->inventory->choices($w, 'items')];
    }
}
