<?php

namespace App\Modules\Settlement\Infrastructure;

use App\Modules\Billing\Infrastructure\BillingRepository;
use Illuminate\Support\Facades\DB;

final class SettlementRepository
{
    public function __construct(private BillingRepository $billing) {}

    public function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    // Settlement is legal-entity wide, not site-level. Require every site of the entity.
    public function entities(object $w, bool $vendor = false)
    {
        $q = $this->q($w, 'legal_entities')->where('status', 'active');
        if ($vendor) {
            return $q->where(function ($q) use ($w) {
                $q->whereIn('id', $this->q($w, 'vendor_invoices')->where('vendor_id', $w->vendor_id)->select('legal_entity_id'))->orWhereIn('id', $this->q($w, 'vendor_payments')->where('vendor_id', $w->vendor_id)->select('legal_entity_id'));
            });
        }
        $sites = $this->q($w, 'sites');

        return $q->whereIn('id', (clone $sites)->select('legal_entity_id'))->whereNotIn('id', $sites->whereNotIn('id', $this->billing->sites($w))->select('legal_entity_id'));
    }

    public function vendors(object $w)
    {
        return $this->q($w, 'vendors')->where('status', 'active');
    }

    public function account(object $w, string $entityId, string $vendorId, bool $vendor = false): array
    {
        if ($vendor) {
            abort_unless((string) $w->vendor_id === $vendorId, 404);
        }
        $entity = $this->entities($w, $vendor)->where('id', $entityId)->first() ?? abort(404);
        $party = $this->vendors($w)->where('id', $vendorId)->first() ?? abort(404);

        return ['entity' => $entity, 'party' => $party];
    }

    public function invoices(object $w, array $a)
    {
        return $this->q($w, 'vendor_invoices')->where('legal_entity_id', $a['entity']->id)->where('vendor_id', $a['party']->id)->where('currency', 'INR')->where('status', 'approved');
    }

    public function invoice(object $w, array $a, string $id, bool $vendor = false): object
    {
        $invoice = $this->invoices($w, $a)->where('id', $id)->first() ?? abort(404);
        // Validate governed workflow, approved closed job, correct site/entity and contact scope.
        $scoped = $this->billing->invoice($w, $id, $vendor);
        $marker = $this->billing->marker($w, $scoped);
        $job = $this->billing->job($w, (string) $marker->job_id, $vendor);
        $site = $this->q($w, 'sites')->where('id', $job->site_id)->first() ?? abort(409);
        abort_unless((string) $site->legal_entity_id === (string) $invoice->legal_entity_id && (string) $job->vendor_id === (string) $invoice->vendor_id && (string) $marker->site_id === (string) $job->site_id, 409, 'Invoice scope mismatch.');

        return $invoice;
    }

    public function payments(object $w, array $a)
    {
        return $this->q($w, 'vendor_payments')->where('legal_entity_id', $a['entity']->id)->where('vendor_id', $a['party']->id)->where('currency', 'INR');
    }

    public function payment(object $w, array $a, string $id): object
    {
        return $this->payments($w, $a)->where('id', $id)->first() ?? abort(404);
    }

    public function requests(object $w, array $a)
    {
        return $this->q($w, 'managed_settlement_requests')->where('legal_entity_id', $a['entity']->id)->where('vendor_id', $a['party']->id);
    }

    public function request(object $w, array $a, string $id): object
    {
        return $this->requests($w, $a)->where('id', $id)->first() ?? abort(404);
    }

    public function lines(object $w, object $request)
    {
        return $this->q($w, 'managed_settlement_lines')->where('request_id', $request->id)->orderBy('id');
    }

    public function schedules(object $w, array $a)
    {
        return $this->q($w, 'managed_payment_schedules')->whereIn('invoice_id', $this->invoices($w, $a)->select('id'));
    }

    public function schedule(object $w, array $a, string $id): object
    {
        return $this->schedules($w, $a)->where('id', $id)->first() ?? abort(404);
    }

    public function activeSchedule(object $w, object $invoice): ?object
    {
        $rows = $this->q($w, 'managed_payment_schedules')->where('invoice_id', $invoice->id)->where('status', 'active')->limit(2)->get();
        abort_if($rows->count() > 1, 409, 'Conflicting due dates.');

        return $rows->first();
    }
}
