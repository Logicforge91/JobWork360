<?php

namespace App\Http\Controllers\Web;

use App\Modules\Dispatch\Application\DispatchService as S;
use App\Modules\Dispatch\Infrastructure\DispatchRepository as Repo;
use App\Modules\Inventory\Infrastructure\InventoryRepository;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Jobs\Infrastructure\JobRepository;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;

final class DispatchController
{
    public function __construct(private S $service, private Repo $repo, private JobRepository $jobs, private InventoryRepository $inventory) {}

    private function page(Request $r, string $v, array $data = [])
    {
        return view('dispatch.'.$v, $data + ['workspace' => $r->attributes->get('manufacturerWorkspace'), 'grants' => $r->attributes->get('manufacturerGrants')]);
    }

    private function done(object $w, string $id, string $msg)
    {
        return redirect()->route('dispatch.show', [$w->slug, $id])->with('status', $msg);
    }

    private function version(): array
    {
        return ['version' => 'required|integer|min:1|max:4294967295'];
    }

    private function transport(): array
    {
        return ['external_ref' => 'nullable|string|max:120', 'transporter' => 'nullable|string|max:160', 'vehicle' => 'nullable|string|max:80'];
    }

    public function index(Request $r)
    {
        $w = $this->service->authorize($r, 'dsp-01.listDispatchs');
        if (is_string($r->input('id')) && preg_match('/^DSP-([1-9][0-9]{0,18})$/D', $r->input('id'), $m)) {
            $r->merge(['id' => $m[1]]);
        }$v = $r->validate(['status' => 'nullable|in:draft,posted,cancelled', 'job_id' => ['nullable', S::ID], 'id' => ['nullable', S::ID]]);
        $q = $this->repo->dispatches($w);
        foreach ($v as $k => $value) {
            if ($value !== null) {
                $q->where($k, $value);
            }
        }
        $items = $q->orderByDesc('id')->paginate(25)->withQueryString();
        $counts = [];
        foreach (['draft', 'posted', 'cancelled'] as $s) {
            $counts[$s] = $this->repo->dispatches($w)->where('status', $s)->count();
        }

        return $this->page($r, 'index', compact('items', 'counts'));
    }

    private function custodyQuery(object $w, $dispatchIds)
    {
        return DB::table('custody_balances as c')->join('dispatch_allocations as a', fn ($j) => $j->on('a.id', '=', 'c.dispatch_allocation_id')->on('a.tenant_id', '=', 'c.tenant_id'))->join('stock_locations as l', fn ($j) => $j->on('l.id', '=', 'c.location_id')->on('l.tenant_id', '=', 'c.tenant_id'))->join('item_batches as b', fn ($j) => $j->on('b.id', '=', 'a.batch_id')->on('b.tenant_id', '=', 'a.tenant_id')->on('b.id', '=', 'c.batch_id'))->join('items as i', fn ($j) => $j->on('i.id', '=', 'b.item_id')->on('i.tenant_id', '=', 'b.tenant_id'))->join('uoms as u', fn ($j) => $j->on('u.id', '=', 'a.uom_id')->on('u.tenant_id', '=', 'a.tenant_id'))->where('c.tenant_id', $w->tenant_id)->whereIn('a.dispatch_id', $dispatchIds)->where('c.base_quantity', '>', 0)->whereIn('l.bucket', ['transit', 'vendor'])->select('c.id', 'a.id as allocation_id', 'a.dispatch_id', 'l.bucket', 'l.site_id', 'l.vendor_id', 'b.lot_no', 'i.sku', 'u.code as unit', 'c.base_quantity')->orderByDesc('c.id');
    }

    public function custody(Request $r)
    {
        $w = $this->service->authorize($r, 'dsp-01.listDispatchs');
        $i = $r->validate(['vendor_id' => ['nullable', S::ID], 'bucket' => 'nullable|in:transit,vendor']);
        $q = $this->custodyQuery($w, $this->repo->dispatches($w)->where('status', 'posted')->select('id'));
        if (! empty($i['vendor_id'])) {
            $q->where('l.vendor_id', $i['vendor_id']);
        }if (! empty($i['bucket'])) {
            $q->where('l.bucket', $i['bucket']);
        }

        return $this->page($r, 'custody', ['items' => $q->paginate(25)->withQueryString()]);
    }

    public function vendorCustody(Request $r)
    {
        abort_unless(S::enabled(), 404);
        $w = $r->attributes->get('vendorWorkspace');
        $ids = $this->repo->q($w, 'dispatches')->where('status', 'posted')->whereIn('id', $this->repo->q($w, 'managed_dispatch_workflows')->select('dispatch_id'))->whereIn('job_id', $this->repo->q($w, 'job_orders')->where('vendor_id', $w->vendor_id)->select('id'))->select('id');
        $items = $this->custodyQuery($w, $ids)->where('l.vendor_id', $w->vendor_id)->paginate(25);

        return view('dispatch.vendor-custody', compact('items') + [
            'workspace' => $w,
            'scope' => [$w->slug, $w->vendor_id],
        ]);
    }

    public function create(Request $r)
    {
        $w = $this->service->authorize($r, 'dsp-01.createDispatch');
        $jobs = $this->jobs->orders($w)->whereIn('status', ['accepted', 'in_progress'])->orderByDesc('id')->limit(500)->get();
        $warehouses = $this->inventory->warehouses($w)->orderBy('id')->limit(500)->get();

        return $this->page($r, 'create', compact('jobs', 'warehouses'));
    }

    public function store(Request $r)
    {
        $w = $this->service->authorize($r, 'dsp-01.createDispatch');
        $i = $r->validate(['job_id' => ['required', S::ID], 'job_version' => 'required|integer|min:1|max:4294967295', 'warehouse_id' => ['required', S::ID]] + $this->transport());

        return $this->done($w, $this->service->create($r, $w, $i), 'Dispatch draft created.');
    }

    public function show(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.getDispatch');
        $d = $this->repo->get($w, $id);
        $job = $this->jobs->order($w, (string) $d->job_id);
        $rows = $this->repo->allocations($w, $d)->get();
        $grants = $r->attributes->get('manufacturerGrants');
        $can = fn ($p) => JobService::can($grants, $p);
        $available = $d->status === 'draft' && $can('dsp-01.updateDispatch') ? $this->repo->available($w, $d)->orderBy('id')->limit(500)->get() : collect();
        $canReview = $can('dsp-01.postDispatch') && $can('dsp-04.resolveDiscrepancy');
        $reports = $canReview || $can('dsp-03.listAcknowledgements') ? $this->repo->reports($w, $d)->get() : collect();
        $acks = $can('dsp-03.listAcknowledgements') ? $this->repo->q($w, 'dispatch_acknowledgements')->whereIn('dispatch_allocation_id', $this->repo->allocations($w, $d)->select('id'))->get() : collect();
        $discrepancies = $can('dsp-04.listDiscrepancys') ? $this->repo->discrepancies($w, $d)->get() : collect();
        $custody = $this->repo->custody($w, $d)->get();
        $number = $this->repo->number($w, $d);
        $timeline = $this->repo->q($w, 'audit_events')->where('resource_type', 'dispatch')->where('resource_id', $id)->orderByDesc('id')->limit(100)->get();
        $transport = json_decode($d->transporter_json ?? '{}', true);

        return $this->page($r, 'show', compact('d', 'job', 'rows', 'available', 'reports', 'acks', 'discrepancies', 'custody', 'number', 'timeline', 'canReview', 'transport'));
    }

    public function edit(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.updateDispatch');

        return $this->done($w, $this->service->edit($r, $w, $id, $r->validate($this->version() + $this->transport())), 'Transport details updated.');
    }

    public function allocate(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.updateDispatch');

        return $this->done($w, $this->service->allocate($r, $w, $id, $r->validate($this->version() + ['reservation_id' => ['required', S::ID]])), 'Reservation allocated (no stock movement yet).');
    }

    public function remove(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.updateDispatch');

        return $this->done($w, $this->service->remove($r, $w, $id, $r->validate($this->version() + ['allocation_id' => ['required', S::ID]])), 'Draft allocation removed.');
    }

    public function cancel(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.updateDispatch');

        return $this->done($w, $this->service->cancel($r, $w, $id, $r->validate($this->version() + ['reason' => 'required|string|max:500', 'confirm' => 'accepted'])), 'Draft cancelled; reservations remain active.');
    }

    public function post(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.postDispatch');

        return $this->done($w, $this->service->post($r, $w, $id, $r->validate($this->version() + ['reason' => 'required|string|max:500', 'confirm' => 'accepted'])), 'Posted: warehouse material transferred to transit.');
    }

    public function review(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.postDispatch');

        return $this->done($w, $this->service->review($r, $w, $id, $r->validate($this->version() + ['report_id' => ['required', S::ID], 'reason' => 'required|string|max:500', 'confirm' => 'accepted'])), 'Report reviewed and confirmed quantity posted; differences remain open.');
    }

    private function document(Request $r, string $id, string $p): array
    {
        $w = $this->service->authorize($r, $p);
        $d = $this->repo->get($w, $id);
        abort_unless($d->status === 'posted', 404);
        $number = $this->repo->number($w, $d) ?? abort(409);
        $rows = $this->repo->allocations($w, $d)->get();
        $snapshot = json_decode($d->particulars_snapshot, true, 512, JSON_THROW_ON_ERROR);
        $transport = json_decode($d->transporter_json ?? '{}', true);

        return compact('w', 'd', 'number', 'rows', 'snapshot', 'transport');
    }

    public function challan(Request $r, string $tenantSlug, string $id)
    {
        return view('dispatch.challan', $this->document($r, $id, 'dsp-02.getChallan'));
    }

    public function download(Request $r, string $tenantSlug, string $id)
    {
        $data = $this->document($r, $id, 'dsp-02.downloadChallan');

        return response(view('dispatch.challan', $data)->render())->header('Content-Type', 'text/html; charset=UTF-8')->header('Content-Disposition', 'attachment; filename="dispatch-'.$id.'.html"');
    }

    public function qr(Request $r, string $tenantSlug, string $id)
    {
        $data = $this->document($r, $id, 'dsp-02.getChallan');
        $url = rtrim((string) config('app.url'), '/').route('dispatch.show', [$data['w']->slug, $id], false);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd)))->writeString($url);

        return response($svg)->header('Content-Type', 'image/svg+xml')->header('X-Content-Type-Options', 'nosniff')->header('Cache-Control', 'no-store');
    }

    public function barcode(Request $r, string $tenantSlug, string $id)
    {
        $this->document($r, $id, 'dsp-02.getChallan');
        $barcode = (new TypeCode128)->getBarcode('DSP-'.$id);
        $svg = (new SvgRenderer)->render($barcode, $barcode->getWidth() * 2, 55);

        return response($svg)->header('Content-Type', 'image/svg+xml')->header('X-Content-Type-Options', 'nosniff')->header('Cache-Control','no-store');
    }
}
