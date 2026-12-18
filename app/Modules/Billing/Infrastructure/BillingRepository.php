<?php

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Jobs\Infrastructure\JobRepository;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Support\Facades\DB;

final class BillingRepository
{
    public function __construct(private JobRepository $jobs, private WorkspaceAccess $access) {}

    public function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    public function sites(object $w): array
    {
        return $this->access->sites($w)->pluck('id')->all();
    }

    public function jobs(object $w, bool $vendor = false)
    {
        $q = $vendor ? $this->q($w, 'job_orders')->where('vendor_id', $w->vendor_id)->whereIn('id', $this->q($w, 'managed_job_workflows')->select('job_id')) : $this->jobs->orders($w);

        return $q->where('status', 'closed')->whereIn('id', $this->q($w, 'managed_job_closure_requests')->where('status', 'approved')->whereNotNull('closure_id')->select('job_id'));
    }

    public function job(object $w, string $id, bool $vendor = false): object
    {
        return $this->jobs($w, $vendor)->where('id', $id)->first() ?? abort(404);
    }

    public function revision(object $w, object $job): object
    {
        return $this->jobs->revision($w, $job);
    }

    public function lines(object $w, object $revision)
    {
        return $this->jobs->lines($w, $revision);
    }

    public function sources(object $w, object $job)
    {
        return $this->q($w, 'managed_billing_sources')->where('job_id', $job->id);
    }

    public function eligibilities(object $w, object $job)
    {
        return $this->q($w, 'billing_eligibilities')->whereIn('id', $this->sources($w, $job)->where('status', 'generated')->whereNotNull('eligibility_id')->select('eligibility_id'));
    }

    public function invoices(object $w, bool $vendor = false)
    {
        $marker = $this->q($w, 'managed_vendor_invoices')->whereIn('job_id', $this->jobs($w, $vendor)->select('id'));
        if (! $vendor) {
            $marker->whereIn('site_id', $this->sites($w));
        }
        $q = $this->q($w, 'vendor_invoices')->whereIn('id', $marker->select('invoice_id'));
        if ($vendor) {
            $q->where('vendor_id', $w->vendor_id);
        }

        return $q;
    }

    public function invoice(object $w, string $id, bool $vendor = false): object
    {
        return $this->invoices($w, $vendor)->where('id', $id)->first() ?? abort(404);
    }

    public function marker(object $w, object $invoice): object
    {
        return $this->q($w, 'managed_vendor_invoices')->where('invoice_id', $invoice->id)->first() ?? abort(409, 'Missing invoice workflow.');
    }

    public function invoiceLines(object $w, object $invoice)
    {
        return $this->q($w, 'invoice_lines')->where('invoice_id', $invoice->id)->orderBy('id');
    }

    public function matches(object $w, object $invoice)
    {
        return $this->q($w, 'invoice_matches')->whereIn('invoice_line_id', $this->invoiceLines($w, $invoice)->reorder()->select('id'));
    }

    public function approvals(object $w, object $invoice)
    {
        return $this->q($w, 'invoice_approvals')->whereIn('match_id', $this->matches($w, $invoice)->select('id'));
    }

    public function credits(object $w, object $invoice)
    {
        return $this->q($w, 'invoice_credits')->whereIn('approval_id', $this->approvals($w, $invoice)->select('id'));
    }

    public function payments(object $w, object $invoice)
    {
        return $this->q($w, 'payment_allocations')->where('invoice_id', $invoice->id);
    }

    public function notes(object $w, object $invoice)
    {
        return $this->q($w, 'managed_billing_notes')->where('invoice_id', $invoice->id);
    }

    public function proposals(object $w, object $invoice)
    {
        return $this->q($w, 'managed_billing_payments')->where('invoice_id', $invoice->id);
    }

    public function rules(object $w)
    {
        return $this->q($w, 'managed_billing_tax_rules')->whereIn('site_id', $this->sites($w));
    }

    public function activeRule(object $w, object $job): object
    {
        $rows = $this->q($w, 'managed_billing_tax_rules')->where('site_id', $job->site_id)->where('status', 'active')->limit(2)->get();
        abort_unless($rows->count() === 1, 409, 'Exactly one reviewed tax rule must be active.');

        return $rows->first();
    }

    public function hasVendorGrant(object $w): bool
    {
        return isset($w->vendor_membership_id) && $this->q($w, 'managed_vendor_billing_grants')->where('vendor_membership_id', $w->vendor_membership_id)->where('status', 'active')->exists();
    }
}
