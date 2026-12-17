<?php

namespace App\Http\Controllers\Web;

use App\Modules\Billing\Application\BillingService as S;
use App\Modules\Billing\Application\DecimalMoney as M;
use App\Modules\Billing\Infrastructure\BillingRepository as Repo;
use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Jobs\Application\JobService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BillingController
{
    public function __construct(private S $service, private Repo $repo) {}

    private function vendor(Request $r): bool
    {
        return $r->routeIs('vendor.billing.*');
    }

    private function read(Request $r, string $p): object
    {
        return $this->vendor($r) ? $this->service->vendor($r) : $this->service->internal($r, $p);
    }

    private function id(Request $r, string $key = 'id'): string
    {
        return (string) $r->route($key);
    }

    private function page(Request $r, object $w, string $v, array $data = [])
    {
        $isVendor = $this->vendor($r);
        $grants = $r->attributes->get('manufacturerGrants');
        $can = fn ($p) => $isVendor || JobService::can($grants, $p);

        return response()->view('billing.'.$v, $data + ['workspace' => $w, 'grants' => $grants, 'can' => $can, 'isVendor' => $isVendor, 'routeBase' => $isVendor ? 'vendor.billing.' : 'billing.', 'billingScope' => $isVendor ? [$w->slug, $w->vendor_id] : [$w->slug]])->header('Cache-Control', 'no-store');
    }

    private function go(Request $r, object $w, string $route, array $ids = [])
    {
        $vendor = $this->vendor($r);

        return redirect()->route(($vendor ? 'vendor.billing.' : 'billing.').$route, array_merge($vendor ? [$w->slug, $w->vendor_id] : [$w->slug], $ids))->with('status', 'Billing workflow updated.');
    }

    private function version(): array
    {
        return ['version' => 'required|integer|min:1|max:4294967295'];
    }

    private function reason(): array
    {
        return ['reason' => 'required|string|max:500', 'confirm' => 'accepted'];
    }

    private function decision(): array
    {
        return $this->version() + $this->reason() + ['decision' => 'required|in:approve,reject'];
    }

    public function index(Request $r)
    {
        $w = $this->read($r, 'fin-01.listInvoices');
        $vendor = $this->vendor($r);
        $i = $r->validate(['status' => 'nullable|in:draft,submitted,matched,disputed,approved,rejected,cancelled', 'invoice_ref' => 'nullable|string|max:120']);
        $q = $this->repo->invoices($w, $vendor);
        foreach ($i as $key => $v) {
            if ($v !== null) {
                $q->where($key, $v);
            }
        }$items = $q->orderByDesc('id')->paginate(25)->withQueryString();
        $counts = [];
        foreach (['draft', 'submitted', 'matched', 'disputed', 'approved'] as $s) {
            $counts[$s] = $this->repo->invoices($w, $vendor)->where('status', $s)->count();
        }
        $jobs = $this->repo->jobs($w, $vendor)->whereIn('id', $this->repo->q($w, 'managed_billing_sources')->where('status', 'generated')->select('job_id'))->orderByDesc('id')->limit(100)->get();
        $balances = [];
        foreach ($items as $invoice) {
            $balances[$invoice->id] = $this->service->balances($w, $invoice);
        }

        return $this->page($r, $w, 'index', compact('items', 'counts', 'jobs', 'balances'));
    }

    public function show(Request $r)
    {
        $w = $this->read($r, 'fin-01.getInvoice');
        $vendor = $this->vendor($r);
        $data = DB::transaction(function () use ($r, $w, $vendor) {
            $invoice = $this->repo->invoice($w, $this->id($r), $vendor);
            $marker = $this->repo->marker($w, $invoice);
            $job = $this->repo->job($w, (string) $marker->job_id, $vendor);
            $lines = $this->repo->invoiceLines($w, $invoice)->get();
            $matches = $this->repo->matches($w, $invoice)->get();
            $eligibles = $this->service->eligibleRows($w, $job);
            $approvals = $this->repo->approvals($w, $invoice)->get();
            $nq = $this->repo->notes($w, $invoice);
            $pq = $this->repo->proposals($w, $invoice);
            if ($vendor) {
                $nq->where('status', 'approved');
                $pq->where('status', 'approved');
            }$notes = $nq->get();
            $payments = $pq->get();
            $canonicalPayments = $this->repo->payments($w, $invoice)->get()->map(function ($a) use ($w, $invoice) {
                $p = $this->repo->q($w, 'vendor_payments')->where('id', $a->payment_id)->where('vendor_id', $invoice->vendor_id)->where('legal_entity_id', $invoice->legal_entity_id)->where('currency', 'INR')->first() ?? abort(409);

                return (object) ['external_ref' => $p->external_ref, 'paid_on' => $p->paid_on, 'amount' => $a->amount, 'reversal_of_id' => $a->reversal_of_id];
            });
            $balance = $this->service->balances($w, $invoice);
            $tax = json_decode($marker->tax_snapshot, true);
            $party = json_decode($marker->party_snapshot, true);

            return compact('invoice', 'marker', 'job', 'lines', 'matches', 'eligibles', 'approvals', 'notes', 'payments', 'canonicalPayments', 'balance', 'tax', 'party');
        });

        return $this->page($r, $w, 'show', $data);
    }

    public function printRecord(Request $r)
    {
        $w = $this->read($r, 'fin-01.getInvoice');
        $invoice = $this->repo->invoice($w, $this->id($r), $this->vendor($r));
        $marker = $this->repo->marker($w, $invoice);
        $lines = $this->repo->invoiceLines($w, $invoice)->get();
        $balance = $this->service->balances($w, $invoice);
        $party = json_decode($marker->party_snapshot, true);
        $tax = json_decode($marker->tax_snapshot, true);

        return $this->page($r, $w, 'print', compact('invoice', 'lines', 'balance', 'party', 'tax'));
    }

    public function create(Request $r)
    {
        $w = $this->read($r, 'fin-01.createInvoice');
        $id = $this->service->createInvoice($r, $w, $this->vendor($r), $r->validate(['job_id' => ['required', S::ID], 'invoice_ref' => 'required|string|max:120', 'invoice_date' => 'required|date_format:Y-m-d|before_or_equal:today']));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function addLine(Request $r)
    {
        $w = $this->read($r, 'fin-01.updateInvoice');
        $id = $this->id($r);
        $this->service->addLine($r, $w, $this->vendor($r), $id, $r->validate($this->version() + ['eligibility_id' => ['required', S::ID], 'quantity' => ['required', 'regex:'.Q::PATTERN], 'unit_rate' => ['required', 'regex:'.M::RATE]]));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function removeLine(Request $r)
    {
        $w = $this->read($r, 'fin-01.updateInvoice');
        $id = $this->id($r);
        $this->service->removeLine($r, $w, $this->vendor($r), $id, $r->validate($this->version() + ['line_id' => ['required', S::ID]]));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function submit(Request $r)
    {
        $w = $this->read($r, 'fin-01.submitInvoice');
        $id = $this->id($r);
        $this->service->submit($r, $w, $this->vendor($r), $id, $r->validate($this->version() + $this->reason()));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function cancel(Request $r)
    {
        $w = $this->read($r, 'fin-01.updateInvoice');
        $id = $this->id($r);
        $this->service->cancel($r, $w, $this->vendor($r), $id, $r->validate($this->version() + $this->reason()));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function matchInvoice(Request $r)
    {
        $w = $this->read($r, 'fin-02.matchInvoice');
        $id = $this->id($r);
        $this->service->matchInvoice($r, $w, $id, $r->validate($this->version() + $this->reason()));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function reviewInvoice(Request $r)
    {
        $w = $this->read($r, 'fin-01.getInvoice');
        $id = $this->id($r);
        $this->service->reviewInvoice($r, $w, $id, $r->validate($this->decision()));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function eligibility(Request $r)
    {
        $w = $this->read($r, 'fin-02.listBillingEligibilities');
        $items = $this->repo->jobs($w)->orderByDesc('id')->paginate(25);

        return $this->page($r, $w, 'eligibility', compact('items'));
    }

    public function eligibilityJob(Request $r)
    {
        $w = $this->read($r, 'fin-02.listBillingEligibilities');
        $job = $this->repo->job($w, $this->id($r));
        $lines = $this->service->closedLines($w, $job);
        $sources = $this->repo->sources($w, $job)->orderByDesc('id')->get();
        $eligibles = $this->service->eligibleRows($w, $job);

        return $this->page($r, $w, 'eligibility-job', compact('job', 'lines', 'sources', 'eligibles'));
    }

    public function proposeSource(Request $r)
    {
        $w = $this->read($r, 'fin-02.listBillingEligibilities');
        $id = $this->id($r);
        $this->service->proposeSource($r, $w, $id, $r->validate($this->reason() + ['line_id' => ['required', S::ID], 'quantity' => ['nullable', 'regex:'.Q::PATTERN]]));

        return $this->go($r, $w, 'eligibilityJob', [$id]);
    }

    public function reviewSource(Request $r)
    {
        $w = $this->read($r, 'fin-02.listBillingEligibilities');
        $id = $this->id($r);
        $this->service->reviewSource($r, $w, $id, $this->id($r, 'record'), $r->validate($this->decision()));

        return $this->go($r, $w, 'eligibilityJob', [$id]);
    }

    public function taxes(Request $r)
    {
        $w = $this->read($r, 'fin-05.listTaxRules');
        $items = $this->repo->rules($w)->orderByDesc('id')->paginate(25);
        $sites = $this->repo->q($w, 'sites')->whereIn('id', $this->repo->sites($w))->where('status', 'active')->get();

        return $this->page($r, $w, 'tax', compact('items', 'sites'));
    }

    public function proposeTax(Request $r)
    {
        $w = $this->read($r, 'fin-05.manageTaxRules');
        $this->service->proposeTax($r, $w, $r->validate($this->reason() + ['site_id' => ['required', S::ID], 'label' => 'required|string|max:100', 'percent' => ['required', 'regex:'.M::PERCENT]]));

        return $this->go($r, $w, 'taxes');
    }

    public function reviewTax(Request $r)
    {
        $w = $this->read($r, 'fin-05.approveTaxRules');
        $this->service->reviewTax($r, $w, $this->id($r), $r->validate($this->decision()));

        return $this->go($r, $w, 'taxes');
    }

    public function grants(Request $r)
    {
        $w = $this->read($r, 'owner');
        $members = $this->repo->q($w, 'vendor_memberships')->orderByDesc('id')->paginate(25);
        $entitlements = $this->repo->q($w, 'managed_vendor_billing_grants')->whereIn('vendor_membership_id', $members->pluck('id'))->get()->keyBy('vendor_membership_id');

        return $this->page($r, $w, 'grants', compact('members', 'entitlements'));
    }

    public function grantVendor(Request $r)
    {
        $w = $this->read($r, 'owner');
        $this->service->grantVendor($r, $w, $r->validate($this->reason() + ['vendor_membership_id' => ['required', S::ID], 'status' => 'required|in:active,revoked']));

        return $this->go($r, $w, 'grants');
    }

    public function proposeNote(Request $r)
    {
        $w = $this->read($r, 'fin-03.postInvoiceCredit');
        $id = $this->id($r);
        $this->service->proposeNote($r, $w, $id, $r->validate($this->version() + $this->reason() + ['approval_id' => ['required', S::ID], 'kind' => 'required|in:vendor_credit,manufacturer_debit', 'reference' => 'required|string|max:120', 'effective_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'net_amount' => ['required', 'regex:'.M::AMOUNT], 'tax_amount' => ['required', 'regex:'.M::AMOUNT]]));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function reviewNote(Request $r)
    {
        $w = $this->read($r, 'fin-03.postInvoiceCredit');
        $id = $this->id($r);
        $this->service->reviewNote($r, $w, $id, $this->id($r, 'record'), $r->validate($this->decision()));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function proposePayment(Request $r)
    {
        $w = $this->read($r, 'fin-04.recordExternalPayment');
        $id = $this->id($r);
        $this->service->proposePayment($r, $w, $id, $r->validate($this->version() + $this->reason() + ['reference' => 'required|string|max:120', 'paid_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'amount' => ['required', 'regex:'.M::AMOUNT]]));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function reviewPayment(Request $r)
    {
        $w = $this->read($r, 'fin-04.allocatePayment');
        $id = $this->id($r);
        $this->service->reviewPayment($r, $w, $id, $this->id($r, 'record'), $r->validate($this->decision()));

        return $this->go($r, $w, 'show', [$id]);
    }

    public function export(Request $r)
    {
        $w = $this->read($r, 'fin-01.listInvoices');
        $vendor = $this->vendor($r);

        return response()->streamDownload(function () use ($w, $vendor) {
            $f = fopen('php://output', 'w');
            fputcsv($f, ['invoice_id', 'reference', 'date', 'status', 'gross_INR', 'credits_INR', 'paid_INR', 'outstanding_INR'], ',', '"', '');
            foreach ($this->repo->invoices($w, $vendor)->orderBy('id')->cursor() as $i) {
                $b = $this->service->balances($w, $i);
                $ref = preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $i->invoice_ref) ? "'".$i->invoice_ref : $i->invoice_ref;
                fputcsv($f, [$i->id, $ref, $i->invoice_date, $i->status, $b['gross'], $b['credited'], $b['paid'], $b['outstanding']], ',', '"', '');
            }fclose($f);
        }, 'vendor-billing-register.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
