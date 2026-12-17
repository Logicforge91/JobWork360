<?php

namespace App\Modules\Settlement\Application;

use App\Modules\Billing\Application\DecimalMoney as M;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Single canonical payment projection shared by the old billing and new settlement screens.
// Financial arithmetic is exact, and unsupported history fails closed.
final class PaymentProjection
{
    private function q(object $w, string $t)
    {
        return DB::table($t)->where('tenant_id', $w->tenant_id);
    }

    private function same($a, $b): bool
    {
        return (string) $a === (string) $b;
    }

    private function meta(object $w, object $p): ?object
    {
        if (! Schema::hasTable('managed_settlement_payment_meta')) {
            return null;
        }

        return $this->q($w, 'managed_settlement_payment_meta')->where('payment_id', $p->id)->first();
    }

    private function origin(object $w, object $p, object $meta): object
    {
        $r = $this->q($w, 'managed_settlement_requests')->where('id', $meta->origin_request_id)->where('result_payment_id', $p->id)->where('status', 'approved')->first() ?? abort(409, 'Payment origin missing.');
        abort_unless($this->same($r->vendor_id, $p->vendor_id) && $this->same($r->legal_entity_id, $p->legal_entity_id) && M::cmp((string) $r->amount, (string) $p->amount) === 0 && $r->external_ref === $p->external_ref && $r->effective_on === $p->paid_on, 409, 'Payment origin inconsistent.');

        return $r;
    }

    private function sameAccount(object $p, object $row): bool
    {
        return $this->same($p->vendor_id, $row->vendor_id) && $this->same($p->legal_entity_id, $row->legal_entity_id) && $p->currency === $row->currency;
    }

    private function allocationInvoice(object $w, object $p, object $a): object
    {
        $inv = $this->q($w, 'vendor_invoices')->where('id', $a->invoice_id)->where('status', 'approved')->first() ?? abort(409, 'Unapproved allocation.');
        abort_unless($this->sameAccount($p, $inv) && $this->q($w, 'managed_vendor_invoices')->where('invoice_id', $inv->id)->exists(), 409, 'Allocation scope inconsistent.');
        abort_unless(M::cmp((string) $a->amount, '0') > 0, 409);

        return $inv;
    }

    private function managedAllocation(object $w, object $p, object $a): void
    {
        $link = $this->q($w, 'managed_settlement_lines')->where('allocation_id', $a->id)->first() ?? abort(409, 'Allocation origin missing.');
        $r = $this->q($w, 'managed_settlement_requests')->where('id', $link->request_id)->where('status', 'approved')->first() ?? abort(409);
        abort_unless($this->same($link->invoice_id, $a->invoice_id) && M::cmp((string) $link->amount, (string) $a->amount) === 0 && $this->same($r->vendor_id, $p->vendor_id) && $this->same($r->legal_entity_id, $p->legal_entity_id) && (($r->action === 'record' && $this->same($r->result_payment_id, $p->id)) || ($r->action === 'allocate' && $this->same($r->target_payment_id, $p->id))), 409, 'Allocation origin inconsistent.');
    }

    public function original(object $w, object $p): array
    {
        abort_unless($p->status === 'posted' && $p->currency === 'INR' && $p->reversal_of_id === null && M::cmp((string) $p->amount, '0') > 0, 409, 'Unsupported payment.');
        $meta = $this->meta($w, $p);
        $kind = 'legacy';
        $origin = null;
        if ($meta) {
            $origin = $this->origin($w, $p, $meta);
            $kind = $meta->kind;
            abort_unless(in_array($kind, ['payment', 'advance'], true) && $origin->action === 'record' && $origin->record_kind === $kind, 409);
        }
        $allocations = $this->q($w, 'payment_allocations')->where('payment_id', $p->id)->orderBy('id')->get();
        $allocated = '0.00';
        foreach ($allocations as $a) {
            abort_if($a->reversal_of_id !== null, 409);
            $this->allocationInvoice($w, $p, $a);
            if ($meta) {
                $this->managedAllocation($w, $p, $a);
            }
            $allocated = M::add($allocated, (string) $a->amount);
        }
        $available = M::sub((string) $p->amount, $allocated);
        if (! $meta) {
            $legacy = $this->q($w, 'managed_billing_payments')->where('payment_id', $p->id)->where('status', 'approved')->first() ?? abort(409, 'Unsupported legacy payment.');
            abort_unless($allocations->count() === 1 && $this->same($legacy->invoice_id, $allocations->first()->invoice_id) && M::cmp((string) $legacy->amount, (string) $p->amount) === 0 && $legacy->reference === $p->external_ref && $available === '0.00', 409, 'Legacy payment inconsistent.');
        } elseif ($kind === 'payment') {
            abort_unless($available === '0.00', 409, 'Normal payment must be fully allocated.');
        }
        $reversals = $this->q($w, 'vendor_payments')->where('reversal_of_id', $p->id)->limit(2)->get();
        abort_if($reversals->count() > 1, 409, 'Duplicate reversals.');
        $reversal = $reversals->first();
        if ($reversal) {
            abort_unless($meta && $reversal->status === 'posted' && $this->sameAccount($p, $reversal) && M::cmp((string) $reversal->amount, (string) $p->amount) === 0, 409, 'Invalid reversal.');
            $rm = $this->meta($w, $reversal) ?? abort(409, 'Unmanaged reversal.');
            $rr = $this->origin($w, $reversal, $rm);
            abort_unless($rm->kind === 'reversal' && $rr->action === 'reverse' && $this->same($rr->target_payment_id, $p->id) && ! $this->q($w, 'vendor_payments')->where('reversal_of_id', $reversal->id)->exists(), 409);
            $rows = $this->q($w, 'payment_allocations')->where('payment_id', $reversal->id)->get();
            abort_unless($rows->count() === $allocations->count(), 409, 'Reversal incomplete.');
            foreach ($allocations as $a) {
                $matches = $rows->where('reversal_of_id', $a->id);
                abort_unless($matches->count() === 1, 409);
                $ra = $matches->first();
                $this->allocationInvoice($w, $reversal, $ra);
                abort_unless($this->same($ra->invoice_id, $a->invoice_id) && M::cmp((string) $ra->amount, (string) $a->amount) === 0, 409);
                $rl = $this->q($w, 'managed_settlement_lines')->where('request_id', $rr->id)->where('allocation_id', $ra->id)->first() ?? abort(409, 'Reversal allocation origin missing.');
                abort_unless($this->same($rl->invoice_id, $a->invoice_id) && M::cmp((string) $rl->amount, (string) $a->amount) === 0, 409);
            }
        }
        foreach ($allocations as $a) {
            $count = $this->q($w, 'payment_allocations')->where('reversal_of_id', $a->id)->count();
            abort_unless($count === ($reversal ? 1 : 0), 409, 'Unexpected allocation reversal.');
        }

        return ['payment' => $p, 'kind' => $kind, 'meta' => $meta, 'origin' => $origin, 'allocations' => $allocations, 'allocated' => $allocated, 'available' => $reversal ? '0.00' : $available, 'reversal' => $reversal];
    }

    public function invoicePaid(object $w, object $invoice): string
    {
        $total = '0.00';
        foreach ($this->q($w, 'payment_allocations')->where('invoice_id', $invoice->id)->get() as $a) {
            $p = $this->q($w, 'vendor_payments')->where('id', $a->payment_id)->first() ?? abort(409);
            abort_unless($this->sameAccount($p, $invoice), 409);
            if ($p->reversal_of_id !== null) {
                $original = $this->q($w, 'vendor_payments')->where('id', $p->reversal_of_id)->first() ?? abort(409);
                $view = $this->original($w, $original);
                abort_unless($this->same($view['reversal']?->id, $p->id) && $a->reversal_of_id !== null, 409);

                continue;
            }
            $view = $this->original($w, $p);
            if (! $view['reversal']) {
                $total = M::add($total, (string) $a->amount);
            }
        }

        return $total;
    }
}
