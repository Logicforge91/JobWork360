<?php

namespace App\Http\Controllers\Web;

use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Jobs\Infrastructure\JobRepository;
use App\Modules\Receipts\Application\ReceiptService as S;
use App\Modules\Receipts\Infrastructure\ReceiptRepository as Repo;
use Illuminate\Http\Request;

final class ReceiptController
{
    public function __construct(private S $service, private Repo $repo, private JobRepository $jobs) {}

    private function page(Request $r, string $v, array $data = [])
    {
        return view('receipts.'.$v, $data + ['workspace' => $r->attributes->get('manufacturerWorkspace'), 'grants' => $r->attributes->get('manufacturerGrants')]);
    }

    private function version(): array
    {
        return ['version' => 'required|integer|min:1|max:4294967295'];
    }

    private function reason(): array
    {
        return ['reason' => 'required|string|max:500', 'confirm' => 'accepted'];
    }

    private function qty(): array
    {
        return ['required', 'regex:'.Q::PATTERN];
    }

    private function lineRules(): array
    {
        return ['quantity' => $this->qty(), 'condition_code' => 'required|in:finished,semi_finished,unprocessed,damaged', 'external_ref' => 'nullable|string|max:120'];
    }

    private function done($w, $id)
    {
        return redirect()->route('receipts.show', [$w->slug, $id])->with('status', 'Receipt workflow updated.');
    }

    public function index(Request $r)
    {
        $w = $this->service->authorize($r, 'rcv-01.listReceipts');
        $i = $r->validate(['status' => 'nullable|in:draft,posted,cancelled', 'job_id' => ['nullable', S::ID]]);
        $q = $this->repo->receipts($w);
        foreach ($i as $key => $v) {
            if ($v !== null) {
                $q->where($key, $v);
            }
        }$items = $q->orderByDesc('id')->paginate(25)->withQueryString();
        $counts = [];
        foreach (['draft', 'posted', 'cancelled'] as $state) {
            $counts[$state] = $this->repo->receipts($w)->where('status', $state)->count();
        }

        return $this->page($r, 'index', compact('items', 'counts'));
    }

    public function hold(Request $r)
    {
        $w = $this->service->authorize($r, 'rcv-03.listInspectionHold');
        $items = $this->repo->q($w, 'stock_balances')->where('quantity', '>', 0)->whereIn('location_id', $this->repo->q($w, 'stock_locations')->whereIn('bucket', ['qc_hold', 'qc_reject', 'rework_hold'])->whereIn('site_id', $this->jobs->orders($w)->select('site_id'))->select('id'))->orderByDesc('id')->paginate(25);
        $locations = $this->repo->q($w, 'stock_locations')->whereIn('id', $items->pluck('location_id'))->get()->keyBy('id');

        return $this->page($r, 'hold', compact('items', 'locations'));
    }

    public function requests(Request $r)
    {
        $w = $this->service->authorize($r, 'job-04.listReturnRequests');
        $i = $r->validate(['status' => 'nullable|in:submitted,partially_received,received,cancelled']);
        $q = $this->repo->requests($w);
        if (! empty($i['status'])) {
            $q->where('status', $i['status']);
        }$items = $q->orderByDesc('id')->paginate(25)->withQueryString();
        $posted = [];
        foreach ($items as $rr) {
            $posted[$rr->id] = $this->repo->postedQty($w, $rr->id);
        }

        return $this->page($r, 'requests', compact('items', 'posted'));
    }

    public function create(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'rcv-01.createReceipt');
        $rr = $this->repo->request($w, $id);
        $job = $this->jobs->order($w, (string) $rr->job_id);
        $warehouses = $this->repo->q($w, 'warehouses')->where('site_id', $job->site_id)->where('status', 'active')->orderBy('name')->get();
        $posted = $this->repo->postedQty($w, $rr->id);

        return $this->page($r, 'create', compact('rr', 'warehouses', 'posted'));
    }

    public function store(Request $r)
    {
        $w = $this->service->authorize($r, 'rcv-01.createReceipt');

        return $this->done($w, $this->service->create($r, $w, $r->validate($this->lineRules() + ['request_id' => ['required', S::ID], 'warehouse_id' => ['required', S::ID]])));
    }

    public function show(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'rcv-01.getReceipt');
        $receipt = $this->repo->receipt($w, $id);
        $line = $this->repo->line($w, $receipt);
        $job = $this->jobs->order($w, (string) $receipt->job_id);
        $number = $this->repo->q($w, 'document_numbers')->where('id', $receipt->document_number_id)->value('display_no');
        $inspection = $this->repo->inspection($w, $line);
        $criterion = $inspection ? $this->repo->q($w, 'qc_criteria')->where('template_id', $inspection->template_id)->where('criterion_code', 'VISUAL')->value('label') : null;
        $result = $inspection ? $this->repo->result($w, $inspection) : null;
        $disposition = $this->repo->disposition($w, $line);
        $rejection = $disposition ? $this->repo->rejection($w, $disposition) : null;
        $actions = $rejection ? $this->repo->actions($w, $rejection)->get() : collect();
        $batch = $this->repo->q($w, 'item_batches')->where('id', $line->batch_id)->first();
        $templates = $this->repo->templates($w)->where('item_id', $batch?->item_id)->where('process_id', $job->process_id)->where('status', 'approved')->get();
        $inspectors = $this->repo->q($w, 'tenant_memberships')->where('status', 'active')->whereNull('revoked_at')->whereIn('id', $this->repo->q($w, 'membership_sites')->where('site_id', $job->site_id)->select('membership_id'))->whereNotIn('id', $this->repo->q($w, 'vendor_memberships')->select('membership_id'))->get(['id']);
        $destinations = $this->repo->q($w, 'stock_locations')->where('warehouse_id', $receipt->warehouse_id)->where('bucket', 'warehouse_available')->where('status', 'active')->get();
        $defects = $this->repo->q($w, 'defect_codes')->where('status', 'active')->get();
        $timeline = $this->repo->q($w, 'audit_events')->where('resource_type', 'material_receipt')->where('resource_id', $id)->orderByDesc('id')->limit(100)->get();

        return $this->page($r, 'show', compact('receipt', 'line', 'job', 'number', 'inspection', 'criterion', 'result', 'disposition', 'rejection', 'actions', 'templates', 'inspectors', 'destinations', 'defects', 'timeline'));
    }

    public function edit(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'rcv-01.updateReceipt');

        return $this->done($w, $this->service->edit($r, $w, $id, $r->validate($this->version() + $this->lineRules())));
    }

    public function cancel(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'rcv-01.updateReceipt');

        return $this->done($w, $this->service->cancel($r, $w, $id, $r->validate($this->version() + $this->reason())));
    }

    public function post(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'rcv-01.postReceipt');

        return $this->done($w, $this->service->post($r, $w, $id, $r->validate($this->version() + $this->reason())));
    }

    public function templates(Request $r)
    {
        $w = $this->service->authorize($r, 'qc-01.listQcTemplates');
        $items = $this->repo->templates($w)->orderByDesc('id')->paginate(25);
        $materials = $this->repo->q($w, 'items')->where('status', 'active')->orderBy('sku')->limit(500)->get();
        $processes = $this->repo->q($w, 'processes')->where('status', 'active')->orderBy('id')->get();
        $defects = JobService::can($r->attributes->get('manufacturerGrants'), 'qc-01.listDefectCodes') ? $this->repo->q($w, 'defect_codes')->orderBy('code')->get() : collect();

        return $this->page($r, 'templates', compact('items', 'materials', 'processes', 'defects'));
    }

    public function template(Request $r)
    {
        $w = $this->service->authorize($r, 'qc-01.createQcTemplate');
        $this->service->createTemplate($r, $w, $r->validate(['item_id' => ['required', S::ID], 'process_id' => ['required', S::ID], 'label' => 'required|string|max:160']));

        return back()->with('status', 'Draft inspection template created.');
    }

    public function approveTemplate(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'qc-01.approveQcTemplate');
        $this->service->approveTemplate($r, $w, $id, $r->validate($this->reason()));

        return back()->with('status', 'Template approved.');
    }

    public function defect(Request $r)
    {
        $w = $this->service->authorize($r, 'qc-01.createDefectCode');
        $this->service->defect($r, $w, $r->validate(['code' => ['required', 'regex:/^[A-Za-z0-9_-]{1,32}$/D'], 'description' => 'required|string|max:255']));

        return back()->with('status', 'Defect code created.');
    }

    public function assign(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'rcv-03.assignInspection');

        return $this->done($w, $this->service->assign($r, $w, $id, $r->validate($this->version() + ['template_id' => ['required', S::ID], 'inspector_id' => ['required', S::ID]])));
    }

    public function inspect(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'qc-01.saveInspectionResults');

        return $this->done($w, $this->service->inspect($r, $w, $id, $r->validate($this->version() + ['accepted' => $this->qty(), 'rejected' => $this->qty(), 'defect_code_id' => ['nullable', S::ID], 'note' => 'required|string|max:500', 'confirm' => 'accepted'])));
    }

    public function approveQc(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'qc-02.postQcDisposition');

        return $this->done($w, $this->service->approveQc($r, $w, $id, $r->validate($this->version() + $this->reason() + ['destination_id' => ['nullable', S::ID]])));
    }

    public function proposeAction(Request $r, string $tenantSlug, string $id)
    {
        $i = $r->validate($this->version() + $this->reason() + ['action' => 'required|in:rework,scrap']);
        $w = $this->service->authorize($r, $i['action'] === 'scrap' ? 'rec-02.createMaterialDisposition' : 'qc-03.createRework');

        return $this->done($w, $this->service->proposeAction($r, $w, $id, $i));
    }

    public function reviewAction(Request $r, string $tenantSlug, string $id)
    {
        $i = $r->validate($this->version() + $this->reason() + ['action' => 'required|in:rework,scrap', 'action_id' => ['required', S::ID], 'decision' => 'required|in:approve,reject']);
        $w = $this->service->authorize($r, $i['action'] === 'scrap' ? ($i['decision'] === 'approve' ? 'rec-02.approveMaterialDisposition' : 'rec-02.rejectMaterialDisposition') : ($i['decision'] === 'approve' ? 'qc-03.approveRework' : 'qc-03.rejectRework'));

        return $this->done($w, $this->service->reviewAction($r, $w, $id, $i));
    }

    public function grn(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'rcv-01.getReceipt');
        $receipt = $this->repo->receipt($w, $id);
        abort_unless($receipt->status === 'posted', 404);
        $line = $this->repo->line($w, $receipt);
        $number = $this->repo->q($w, 'document_numbers')->where('id', $receipt->document_number_id)->value('display_no') ?? abort(409);
        $snapshot = json_decode($this->repo->q($w, 'managed_receipt_workflows')->where('receipt_id', $id)->value('snapshot'), true, 512, JSON_THROW_ON_ERROR);

        return response()->view('receipts.grn', compact('receipt', 'line', 'number', 'snapshot'))->header('Cache-Control', 'no-store');
    }

    private function vendor(Request $r)
    {
        abort_unless(S::enabled(), 404);

        return $r->attributes->get('vendorWorkspace');
    }

    public function vendorReturns(Request $r)
    {
        $w = $this->vendor($r);
        $items = $this->repo->requests($w, true)->orderByDesc('id')->paginate(25);
        $allocations = $this->repo->allocations($w, true)->whereIn('id', $this->repo->q($w, 'custody_balances')->where('base_quantity', '>', 0)->whereIn('location_id', $this->repo->q($w, 'stock_locations')->where('bucket', 'vendor')->where('vendor_id', $w->vendor_id)->select('id'))->select('dispatch_allocation_id'))->orderByDesc('id')->limit(500)->get();
        $posted = [];
        foreach ($items as $rr) {
            $posted[$rr->id] = $this->repo->postedQty($w, $rr->id);
        }

        return view('receipts.vendor', compact('items', 'allocations', 'posted') + [
            'workspace' => $w,
            'scope' => [$w->slug, $w->vendor_id],
        ]);
    }

    public function vendorStore(Request $r)
    {
        $w = $this->vendor($r);
        $this->service->requestReturn($r, $w, $r->validate(['allocation_id' => ['required', S::ID], 'quantity' => $this->qty(), 'note' => 'required|string|max:500', 'external_ref' => 'nullable|string|max:120']));

        return back()->with('status', 'Return request submitted; stock is unchanged.');
    }

    public function vendorCancel(Request $r, string $tenantSlug, string $vendorId, string $id)
    {
        $w = $this->vendor($r);
        $this->service->cancelReturn($r, $w, $id, $r->validate($this->reason()));

        return back()->with('status','Outstanding return cancelled.');
    }
}
