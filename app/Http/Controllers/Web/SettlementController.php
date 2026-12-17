<?php

namespace App\Http\Controllers\Web;

use App\Modules\Billing\Application\DecimalMoney as M;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Settlement\Application\PaymentProjection;
use App\Modules\Settlement\Application\SettlementService as S;
use App\Modules\Settlement\Infrastructure\SettlementRepository as Repo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SettlementController
{
    public function __construct(private S $service, private Repo $repo, private PaymentProjection $projection) {}

    private function vendor(Request $r): bool
    {
        return $r->routeIs('vendor.settlement.*');
    }

    private function read(Request $r): object
    {
        return $this->vendor($r) ? $this->service->vendor($r) : $this->service->internal($r, 'fin-06.listSettlements');
    }

    private function id(Request $r, string $key): string
    {
        return (string) $r->route($key);
    }

    private function base(Request $r, object $w): array
    {
        return $this->vendor($r) ? [$w->slug, $w->vendor_id] : [$w->slug];
    }

    private function ids(Request $r, object $w): array
    {
        return [$this->id($r, 'entity'), $this->vendor($r) ? (string) $w->vendor_id : $this->id($r, 'party')];
    }

    private function account(Request $r, object $w): array
    {
        [$e,$p] = $this->ids($r, $w);

        return $this->repo->account($w, $e, $p, $this->vendor($r));
    }

    private function args(Request $r, object $w): array
    {
        [$e,$p] = $this->ids($r, $w);

        return array_merge($this->base($r, $w), $this->vendor($r) ? [$e] : [$e, $p]);
    }

    private function page(Request $r, object $w, string $name, array $data = [])
    {
        $vendor = $this->vendor($r);
        $grants = $r->attributes->get('manufacturerGrants');
        $can = fn ($p) => ! $vendor && JobService::can($grants, $p);

        return response()->view('settlement.'.$name, $data + ['workspace' => $w, 'grants' => $grants, 'isVendor' => $vendor, 'can' => $can, 'routeBase' => $vendor ? 'vendor.settlement.' : 'settlement.', 'scope' => $this->base($r, $w), 'args' => $this->args($r, $w)])->header('Cache-Control', 'no-store');
    }

    private function redirectAccount(Request $r, object $w)
    {
        return redirect()->route('settlement.account', $this->args($r, $w))->with('status', 'Settlement workflow updated.');
    }

    private function reason(): array
    {
        return ['reason' => 'required|string|max:500', 'confirm' => 'accepted'];
    }

    private function decision(): array
    {
        return $this->reason() + ['version' => 'required|integer|min:1|max:4294967295', 'decision' => 'required|in:approve,reject'];
    }

    private function dated(): array
    {
        return $this->reason() + ['effective_on' => 'required|date_format:Y-m-d|before_or_equal:today'];
    }

    private function lineRules(): array
    {
        return ['lines' => 'nullable|array|max:50', 'lines.*' => 'array:invoice_id,amount', 'lines.*.invoice_id' => ['nullable', 'required_with:lines.*.amount', S::ID], 'lines.*.amount' => ['nullable', 'required_with:lines.*.invoice_id', 'regex:'.M::AMOUNT]];
    }

    private function cleanLines(array $i): array
    {
        $i['lines'] = array_values(array_filter($i['lines'] ?? [], fn ($l) => ! empty($l['invoice_id']) || isset($l['amount'])));

        return $i;
    }

    public function index(Request $r)
    {
        $w = $this->read($r);
        $vendor = $this->vendor($r);
        $data = $r->validate(['entity' => ['nullable', S::ID], 'party' => ['nullable', S::ID]]);
        if (isset($data['entity']) && ($vendor || isset($data['party']))) {
            $e = $data['entity'];
            $p = $vendor ? (string) $w->vendor_id : $data['party'];
            $this->repo->account($w, $e, $p, $vendor);

            return redirect()->route($vendor ? 'vendor.settlement.account' : 'settlement.account', array_merge($this->base($r, $w), $vendor ? [$e] : [$e, $p]));
        }
        $entities = $this->repo->entities($w, $vendor)->orderBy('legal_name')->get();
        $parties = $vendor ? collect() : $this->repo->vendors($w)->orderBy('display_name')->get();

        return $this->page($r, $w, 'index', compact('entities', 'parties'));
    }

    public function accountPage(Request $r)
    {
        $w = $this->read($r);
        $a = $this->account($r, $w);
        $report = DB::transaction(fn () => $this->service->report($w, $a, $this->vendor($r)));

        return $this->page($r, $w, 'account', $a + $report);
    }

    public function export(Request $r)
    {
        $w = $this->read($r);
        $a = $this->account($r, $w);
        $data = DB::transaction(fn () => $this->service->report($w, $a, $this->vendor($r)));

        return response()->streamDownload(function () use ($data) {
            $f = fopen('php://output', 'w');
            fputcsv($f, ['date', 'type', 'reference', 'increase_payable_INR', 'decrease_payable_INR', 'net_position_INR'], ',', '"', '');
            foreach ($data['entries'] as $e) {
                $ref = preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $e['ref']) ? "'".$e['ref'] : $e['ref'];
                fputcsv($f, [$e['date'], $e['type'], $ref, $e['increase'], $e['decrease'], $e['running']], ',', '"', '');
            }fclose($f);
        }, 'vendor-settlement-statement.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function payment(Request $r)
    {
        $w = $this->read($r);
        $a = $this->account($r, $w);
        $data = DB::transaction(function () use ($w, $a, $r) {
            $p = $this->repo->payment($w, $a, $this->id($r, 'id'));
            $orig = $p->reversal_of_id === null ? $p : $this->repo->payment($w, $a, (string) $p->reversal_of_id);
            $view = $this->projection->original($w, $orig);
            abort_unless($p->reversal_of_id === null || (string) ($view['reversal']?->id) === (string) $p->id, 409);
            $meta = $this->repo->q($w, 'managed_settlement_payment_meta')->where('payment_id', $p->id)->first();
            $report = $this->service->report($w, $a);

            return compact('p', 'view', 'meta') + ['invoices' => $report['invoices']];
        });

        return $this->page($r, $w, 'payment', $a + $data);
    }

    public function requests(Request $r)
    {
        $w = $this->read($r);
        $a = $this->account($r, $w);
        $status = $r->validate(['status' => 'nullable|in:proposed,approved,rejected'])['status'] ?? null;
        $q = $this->repo->requests($w, $a);
        if ($status) {
            $q->where('status', $status);
        }$items = $q->orderByDesc('id')->paginate(25)->withQueryString();

        return $this->page($r, $w, 'requests', $a + compact('items'));
    }

    public function requestPage(Request $r)
    {
        $w = $this->read($r);
        $a = $this->account($r, $w);
        $record = $this->repo->request($w, $a, $this->id($r, 'id'));
        $lines = $this->repo->lines($w, $record)->get();

        return $this->page($r, $w, 'request', $a + compact('record', 'lines'));
    }

    public function schedules(Request $r)
    {
        $w = $this->read($r);
        $a = $this->account($r, $w);
        $items = $this->repo->schedules($w, $a)->orderByDesc('id')->paginate(25);
        $report = DB::transaction(fn () => $this->service->report($w, $a));

        return $this->page($r, $w, 'schedules', $a + compact('items') + ['invoices' => $report['invoices']]);
    }

    public function record(Request $r)
    {
        $w = $this->read($r);
        [$e,$p] = $this->ids($r, $w);
        $i = $this->cleanLines($r->validate($this->dated() + $this->lineRules() + ['kind' => 'required|in:payment,advance', 'external_ref' => 'required|string|max:120', 'amount' => ['required', 'regex:'.M::AMOUNT]]));
        $id = $this->service->proposeRecord($r, $w, $e, $p, $i);

        return redirect()->route('settlement.requestPage', array_merge($this->args($r, $w), [$id]))->with('status', 'Payment proposal recorded.');
    }

    public function allocate(Request $r)
    {
        $w = $this->read($r);
        [$e,$p] = $this->ids($r, $w);
        $i = $this->cleanLines($r->validate($this->dated() + $this->lineRules()));
        $id = $this->service->proposeAllocation($r, $w, $e, $p, $this->id($r, 'id'), $i);

        return redirect()->route('settlement.requestPage', array_merge($this->args($r, $w), [$id]))->with('status', 'Allocation proposed.');
    }

    public function reverse(Request $r)
    {
        $w = $this->read($r);
        [$e,$p] = $this->ids($r, $w);
        $id = $this->service->proposeReverse($r, $w, $e, $p, $this->id($r, 'id'), $r->validate($this->dated() + ['external_ref' => 'required|string|max:120']));

        return redirect()->route('settlement.requestPage', array_merge($this->args($r, $w), [$id]))->with('status', 'Reversal proposed.');
    }

    public function reconcile(Request $r)
    {
        $w = $this->read($r);
        [$e,$p] = $this->ids($r, $w);
        $id = $this->service->proposeReconcile($r, $w, $e, $p, $this->id($r, 'id'), $r->validate($this->dated()));

        return redirect()->route('settlement.requestPage', array_merge($this->args($r, $w), [$id]))->with('status', 'Reconciliation proposed.');
    }

    public function review(Request $r)
    {
        $w = $this->read($r);
        [$e,$p] = $this->ids($r, $w);
        $id = $this->id($r, 'id');
        $this->service->review($r, $w, $e, $p, $id, $r->validate($this->decision()));

        return redirect()->route('settlement.requestPage', array_merge($this->args($r, $w), [$id]))->with('status', 'Request reviewed.');
    }

    public function proposeSchedule(Request $r)
    {
        $w = $this->read($r);
        [$e,$p] = $this->ids($r, $w);
        $this->service->proposeSchedule($r, $w, $e, $p, $r->validate($this->reason() + ['invoice_id' => ['required', S::ID], 'due_on' => 'required|date_format:Y-m-d']));

        return redirect()->route('settlement.schedules', $this->args($r, $w))->with('status', 'Due-date proposal recorded.');
    }

    public function reviewSchedule(Request $r)
    {
        $w = $this->read($r);
        [$e,$p] = $this->ids($r, $w);
        $this->service->reviewSchedule($r, $w, $e, $p, $this->id($r, 'id'), $r->validate($this->decision()));

        return redirect()->route('settlement.schedules', $this->args($r, $w))->with('status','Due-date proposal reviewed.');
    }
}
