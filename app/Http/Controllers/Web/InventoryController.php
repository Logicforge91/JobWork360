<?php

namespace App\Http\Controllers\Web;

use App\Modules\Inventory\Application\InventoryService as S;
use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Inventory\Infrastructure\InventoryRepository as Repo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InventoryController
{
    public function __construct(private S $service, private Repo $repo) {}

    private function w(Request $r, string $p): object
    {
        return $this->service->authorize($r, $p === S::OWNER ? $p : 'tenant.'.$p);
    }

    private function page(Request $r, string $view, array $data = [])
    {
        return view('inventory.'.$view, $data + ['workspace' => $r->attributes->get('manufacturerWorkspace'), 'grants' => $r->attributes->get('manufacturerGrants')]);
    }

    private function rows(Request $r, string $p, string $table, string $kind, array $choices = [])
    {
        $w = $this->w($r, $p);

        return $this->page($r, 'masters', ['kind' => $kind, 'items' => $this->repo->q($w, $table)->orderByDesc('id')->paginate(25)] + $choices);
    }

    private function done(string $message)
    {
        return back()->with('status', $message);
    }

    private function itemQuery(Request $r, object $w)
    {
        $i = $r->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|string|max:100']);
        $q = $this->repo->q($w, 'items');
        if (! empty($i['q'])) {
            $q->where(fn ($q) => $q->where('sku', 'like', '%'.$i['q'].'%')->orWhere('description', 'like', '%'.$i['q'].'%'));
        }if (! empty($i['category'])) {
            $q->where('category', $i['category']);
        }

        return $q->orderBy('sku');
    }

    public function index(Request $r)
    {
        $w = $this->w($r, 'mas-02.listItems');

        return $this->page($r, 'items', ['items' => $this->itemQuery($r, $w)->paginate(25)->withQueryString()]);
    }

    public function create(Request $r)
    {
        $w = $this->w($r, 'mas-02.createItem');

        return $this->page($r, 'editor', ['item' => null, 'units' => $this->repo->choices($w, 'uoms')]);
    }

    public function edit(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-02.updateItem');

        return $this->page($r, 'editor', ['item' => $this->repo->q($w, 'items')->where('id', $id)->first() ?? abort(404), 'units' => collect()]);
    }

    public function save(Request $r, string $tenantSlug, ?string $id = null)
    {
        $w = $this->w($r, 'mas-02.'.($id ? 'updateItem' : 'createItem'));
        $this->service->item($r, $w, $r->validate(S::itemRules(! $id)), $id);

        return $this->done('Material saved.');
    }

    public function retire(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-02.retireItem');
        $this->service->retire($r, $w, $id, $r->validate(['version' => 'required|integer|min:1', 'reason' => 'required|string|max:500']));

        return redirect()->route('inventory.index', $w->slug)->with('status', 'Unused material retired.');
    }

    public function units(Request $r)
    {
        return $this->rows($r, 'mas-02.listUnits', 'uoms', 'units');
    }

    public function unit(Request $r)
    {
        $w = $this->w($r, 'mas-02.createUnit');
        $this->service->unit($r, $w, $r->validate(['code' => 'required|alpha_dash:ascii|max:32', 'name' => 'required|string|max:160', 'dimension' => 'required|in:'.implode(',', array_keys(config('reference.inventory.dimensions'))), 'precision_digits' => 'required|integer|min:0|max:6']));

        return $this->done('Unit created.');
    }

    public function batches(Request $r)
    {
        $w = $this->w($r, 'mas-02.listBatchs');

        return $this->rows($r, 'mas-02.listBatchs', 'item_batches', 'batches', ['materials' => $this->repo->choices($w, 'items')]);
    }

    public function batch(Request $r)
    {
        $w = $this->w($r, 'mas-02.createBatch');
        $this->service->batch($r, $w, $r->validate(['item_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'lot_no' => 'required|string|max:120', 'manufactured_on' => 'nullable|date_format:Y-m-d|after_or_equal:1000-01-01|before_or_equal:9999-12-31']));

        return $this->done('Batch created.');
    }

    public function conversions(Request $r)
    {
        $w = $this->w($r, 'mas-02.listItemUnits');

        return $this->rows($r, 'mas-02.listItemUnits', 'item_uoms', 'conversions', ['materials' => $this->repo->choices($w, 'items'), 'units' => $this->repo->choices($w, 'uoms')]);
    }

    public function conversion(Request $r)
    {
        $w = $this->w($r, 'mas-02.createItemUnit');
        $this->service->conversion($r, $w, $r->validate(['item_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'uom_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'factor_to_base' => ['required', 'regex:/^(0|[1-9][0-9]{0,11})(\.[0-9]{1,8})?$/D']]));

        return $this->done('Conversion registered.');
    }

    public function locations(Request $r)
    {
        $w = $this->w($r, 'mas-02.listStockLocations');

        return $this->page($r, 'locations', ['items' => $this->repo->physical($w)->orderBy('site_id')->orderBy('code')->paginate(25), 'warehouses' => $this->repo->warehouses($w)->orderBy('id')->limit(1000)->get()]);
    }

    public function location(Request $r)
    {
        $w = $this->w($r, S::OWNER);
        $this->service->location($r, $w, $r->validate(['warehouse_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'code' => 'required|alpha_dash:ascii|max:100']));

        return $this->done('Stock location created.');
    }

    public function balances(Request $r)
    {
        $w = $this->w($r, 'mas-02.listStockBalances');
        $q = $this->repo->balances($w);
        $i = $r->validate(['location_id' => 'nullable|regex:/^[1-9][0-9]{0,18}$/D', 'batch_id' => 'nullable|regex:/^[1-9][0-9]{0,18}$/D']);
        foreach ($i as $key => $value) {
            if ($value !== null) {
                $q->where($key, $value);
            }
        }

        return $this->page($r, 'balances', ['items' => DB::query()->fromSub($q, 'b')->join('item_batches as lot', fn ($j) => $j->on('lot.id', '=', 'b.batch_id')->on('lot.tenant_id', '=', 'b.tenant_id'))->join('items as i', fn ($j) => $j->on('i.id', '=', 'lot.item_id')->on('i.tenant_id', '=', 'lot.tenant_id'))->join('stock_locations as l', fn ($j) => $j->on('l.id', '=', 'b.location_id')->on('l.tenant_id', '=', 'b.tenant_id'))->select('b.*', 'lot.lot_no', 'i.sku', 'l.code as location_code', DB::raw('(b.quantity-b.reserved_qty) as available_qty'))->orderByDesc('b.id')->paginate(25)->withQueryString()]);
    }

    public function ledger(Request $r)
    {
        $w = $this->w($r, 'rcv-04.listStockMovements');
        $q = $this->repo->ledger($w);
        $i = $r->validate(['batch_id' => 'nullable|regex:/^[1-9][0-9]{0,18}$/D']);
        if (! empty($i['batch_id'])) {
            $q->where('batch_id', $i['batch_id']);
        }

        return $this->page($r, 'ledger', ['items' => DB::query()->fromSub($q, 'm')->join('stock_events as e', fn ($j) => $j->on('e.id', '=', 'm.event_id')->on('e.tenant_id', '=', 'm.tenant_id'))->join('stock_locations as f', fn ($j) => $j->on('f.id', '=', 'm.from_location_id')->on('f.tenant_id', '=', 'm.tenant_id'))->join('stock_locations as t', fn ($j) => $j->on('t.id', '=', 'm.to_location_id')->on('t.tenant_id', '=', 'm.tenant_id'))->select('m.*', 'e.event_type', 'e.posted_at', 'f.code as from_code', 't.code as to_code')->orderByDesc('m.id')->paginate(25)->withQueryString()]);
    }

    public function postForm(Request $r)
    {
        $w = $this->w($r, 'mas-02.postOpeningStock');

        return $this->page($r, 'post', ['locations' => $this->repo->physical($w)->where('status', 'active')->orderBy('id')->limit(1000)->get(), 'batches' => $this->repo->choices($w, 'item_batches')]);
    }

    public function post(Request $r)
    {
        $i = $r->validate(['type' => 'required|in:'.implode(',', array_keys(config('reference.inventory.posting_types'))), 'location_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'destination_id' => 'required_if:type,transfer|exclude_unless:type,transfer|regex:/^[1-9][0-9]{0,18}$/D', 'batch_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'quantity' => ['required', 'regex:'.Q::PATTERN], 'reason' => 'required|string|max:500', 'confirm' => 'accepted']);
        $w = $this->w($r, $i['type'] === 'opening' ? 'mas-02.postOpeningStock' : S::OWNER);
        $id = $this->service->post($r, $w, $i);

        return $this->done('Stock event '.$id.' committed.');
    }

    public function low(Request $r)
    {
        $w = $this->w($r, 'mas-02.listStockBalances');
        $sites = $this->repo->sites($w);
        $site = $r->validate(['site' => 'nullable|regex:/^[1-9][0-9]{0,18}$/D'])['site'] ?? null;
        if ($site !== null) {
            abort_unless(in_array($site, array_map('strval', $sites), true), 404);
        }$site = $site ?? ($sites[0] ?? null);
        $totals = DB::table('stock_balances as b')->join('item_batches as lot', fn ($j) => $j->on('lot.id', '=', 'b.batch_id')->on('lot.tenant_id', '=', 'b.tenant_id'))->where('b.tenant_id', $w->tenant_id)->whereIn('b.location_id', $this->repo->physical($w)->where('site_id', $site)->where('status', 'active')->select('id'))->select('lot.item_id', DB::raw('SUM(b.quantity-b.reserved_qty) as available'))->groupBy('lot.item_id');
        $rows = DB::table('items as i')->leftJoinSub($totals, 't', 't.item_id', '=', 'i.id')->where('i.tenant_id', $w->tenant_id)->where('i.status', 'active')->where('i.reorder_level', '>', 0)->whereRaw('COALESCE(t.available,0)<i.reorder_level')->select('i.sku', 'i.description', 'i.reorder_level', DB::raw('COALESCE(t.available,0) as available'))->orderBy('i.sku');
        if ($site === null) {
            $rows->whereRaw('1=0');
        }

        return $this->page($r, 'low', ['items' => $rows->paginate(25)->withQueryString(), 'sites' => DB::table('sites')->where('tenant_id', $w->tenant_id)->whereIn('id', $sites)->orderBy('code')->get(), 'site' => $site]);
    }

    public function importPage(Request $r)
    {
        $this->w($r, 'mas-02.createItem');

        return $this->page($r, 'import');
    }

    public function import(Request $r)
    {
        $w = $this->w($r, 'mas-02.createItem');
        $r->validate(['file' => 'required|file|max:512|extensions:csv', 'confirm' => 'accepted']);
        $this->service->import($r, $w, $r->file('file')->getRealPath());

        return $this->done('Material CSV committed.');
    }

    public function export(Request $r)
    {
        $w = $this->w($r, 'mas-02.listItems');
        $rows = $this->itemQuery($r, $w)->limit(5001)->get();
        abort_if($rows->count() > 5000, 422, 'Narrow filters before export.');

        return response()->streamDownload(function () use ($rows) {
            $f = fopen('php://output', 'w');
            fputcsv($f, S::CSV, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($f, array_map(fn ($k) => S::safeCsv($row->$k), S::CSV), ',', '"', '');
            }fclose($f);
        }, 'materials.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
