<?php

namespace App\Http\Controllers\Web;

use App\Modules\Tenancy\Application\Services\VendorMasterService as S;
use App\Modules\Tenancy\Infrastructure\Repositories\VendorMasterRepository as Repo;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class VendorMasterController
{
    public function __construct(private S $service, private Repo $repo) {}

    private function w(Request $r, string $p): object
    {
        return $this->service->authorize($r, 'tenant.'.$p);
    }

    private function page(Request $r, string $view, array $data = [])
    {
        return view('vendormaster.'.$view, $data + ['workspace' => $r->attributes->get('manufacturerWorkspace'), 'grants' => $r->attributes->get('manufacturerGrants')]);
    }

    private function filters(Request $r): array
    {
        return $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:'.implode(',', array_keys(config('reference.vendor_master.statuses')))]);
    }

    private function detail(object $w, string $id, string $msg)
    {
        return redirect()->route('vendormaster.show', [$w->slug, $id])->with('status', $msg);
    }

    private function backTab(object $w, string $id, string $tab, string $msg)
    {
        return redirect()->route('vendormaster.'.$tab, [$w->slug, $id])->with('status', $msg);
    }

    public function index(Request $r)
    {
        $w = $this->w($r, 'mas-01.listVendors');

        return $this->page($r, 'index', ['items' => $this->repo->directory($w, $this->filters($r))->paginate(25)->withQueryString()]);
    }

    public function create(Request $r)
    {
        $this->w($r, 'mas-01.createVendor');

        return $this->page($r, 'editor', ['vendor' => null]);
    }

    public function show(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.getVendor');

        return $this->page($r, 'show', ['vendor' => $this->repo->vendor($w, $id)]);
    }

    public function edit(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.updateVendor');

        return $this->page($r, 'editor', ['vendor' => $this->repo->vendor($w, $id)]);
    }

    public function store(Request $r)
    {
        $w = $this->w($r, 'mas-01.createVendor');
        $id = $this->service->save($r, $w, $r->validate(S::profileRules(true)));

        return redirect()->route('vendormaster.index', $w->slug)->with('status', 'Vendor created.');
    }

    public function update(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.updateVendor');
        $this->service->save($r, $w, $r->validate(S::profileRules(false)), $id);

        return back()->with('status', 'Profile saved.');
    }

    public function status(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.suspendVendor');
        $this->service->status($r, $w, $id, $r->validate(['version' => 'required|integer|min:1', 'status' => 'required|in:'.implode(',', config('reference.vendor_master.transition_statuses')), 'reason' => 'required|string|max:500']));

        return back()->with('status', 'Vendor status updated.');
    }

    public function contacts(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.listContacts');

        return $this->page($r, 'contacts', ['vendor' => $this->repo->vendor($w, $id), 'items' => $this->repo->children($w, $id, 'vendor_contacts')->orderBy('id')->paginate(20)]);
    }

    public function contact(Request $r, string $tenantSlug, string $id, ?string $contact = null)
    {
        $w = $this->w($r, 'mas-01.'.($contact ? 'updateContact' : 'createContact'));
        $this->service->contact($r, $w, $id, $r->validate(['name' => 'required|string|max:160', 'phone' => 'nullable|string|max:80', 'email' => $contact ? 'prohibited' : 'required|email:rfc|max:255', 'expected_updated_at' => $contact ? 'required|string|max:40' : 'prohibited']), $contact);

        return back()->with('status', 'Contact saved.');
    }

    public function processes(Request $r)
    {
        $w = $this->w($r, 'mas-01.listProcesss');

        return $this->page($r, 'processes', ['items' => $this->repo->query($w, 'processes')->orderBy('id')->paginate(25)]);
    }

    public function process(Request $r)
    {
        $w = $this->w($r, 'mas-01.createProcess');
        $this->service->process($r, $w, $r->validate(['code' => 'required|alpha_dash:ascii|max:32', 'name' => 'required|string|max:160']));

        return back()->with('status', 'Process created.');
    }

    public function capabilities(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.listCapabilities');

        return $this->page($r, 'capabilities', ['vendor' => $this->repo->vendor($w, $id), 'items' => $this->repo->children($w, $id, 'vendor_capabilities')->orderBy('id')->paginate(20), 'processes' => $this->repo->choices($w, 'processes')]);
    }

    public function capability(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.addCapability');
        $this->service->capability($r, $w, $id, $r->validate(['process_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'status' => 'required|in:'.implode(',', array_keys(config('reference.vendor_master.capability_statuses'))), 'notes' => 'nullable|string|max:1000']));

        return back()->with('status', 'Capability saved.');
    }

    public function rates(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-03.listRates');

        return $this->page($r, 'rates', ['vendor' => $this->repo->vendor($w, $id), 'items' => $this->repo->children($w, $id, 'vendor_rates')->orderByDesc('id')->paginate(20), 'materials' => $this->repo->choices($w, 'items'), 'processes' => $this->repo->choices($w, 'processes'), 'units' => $this->repo->choices($w, 'uoms')]);
    }

    public function rate(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-03.createRate');
        $this->service->rate($r, $w, $id, $r->validate(['item_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'process_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'uom_id' => 'required|regex:/^[1-9][0-9]{0,18}$/D', 'billing_basis' => 'required|in:'.implode(',', array_keys(config('reference.jobs.billing_basis'))), 'unit_rate' => ['required', 'regex:/^(0|[1-9][0-9]{0,11})(\.[0-9]{1,8})?$/D'], 'effective_from' => 'required|date_format:Y-m-d|after_or_equal:1000-01-01|before_or_equal:9999-12-30', 'effective_to' => 'nullable|date_format:Y-m-d|after:effective_from|before_or_equal:9999-12-31']));

        return back()->with('status', 'Rate draft created.');
    }

    public function transition(Request $r, string $tenantSlug, string $id, string $rate)
    {
        $i = $r->validate(['action' => 'required|in:'.implode(',', array_keys(config('reference.vendor_master.rate_actions'))), 'reason' => 'required|string|max:500']);
        $w = $this->w($r, 'mas-03.'.$i['action'].'Rate');
        $this->service->transitionRate($r, $w, $id, $rate, $i);

        return back()->with('status', 'Rate state updated.');
    }

    public function closeRate(Request $r, string $tenantSlug, string $id, string $rate)
    {
        $w = $this->w($r, 'mas-03.approveRate');
        $i = $r->validate(['effective_to' => 'required|date_format:Y-m-d|before_or_equal:9999-12-31', 'expected_end' => 'nullable|string|max:40', 'reason' => 'required|string|max:500']);
        $this->service->closeRate($r, $w, $id, $rate, $i);

        return back()->with('status', 'Rate end shortened.');
    }

    public function documents(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.getVendor');

        return $this->page($r, 'documents', ['vendor' => $this->repo->vendor($w, $id), 'items' => $this->repo->children($w, $id, 'vendor_document_register')->orderByDesc('id')->paginate(20)]);
    }

    public function document(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r, 'mas-01.updateVendor');
        $i = $r->validate(['document_type' => 'required|in:'.implode(',', array_keys(config('reference.vendor_master.document_types'))), 'reference' => 'required|string|max:160', 'issued_on' => 'nullable|date_format:Y-m-d|after_or_equal:1000-01-01|before_or_equal:9999-12-31', 'expires_on' => 'nullable|date_format:Y-m-d|after_or_equal:1000-01-01|before_or_equal:9999-12-31']);
        if (! empty($i['issued_on']) && ! empty($i['expires_on']) && $i['expires_on'] < $i['issued_on']) {
            throw ValidationException::withMessages(['expires_on' => 'Expiry must not precede issue.']);
        }$this->service->document($r, $w, $id, $i);

        return back()->with('status', 'Document reference registered.');
    }

    public function retireDocument(Request $r, string $tenantSlug, string $id, string $document)
    {
        $w = $this->w($r, 'mas-01.updateVendor');
        $this->service->retireDocument($r, $w, $id, $document, $r->validate(['reason' => 'required|string|max:500']));

        return back()->with('status', 'Document reference retired.');
    }

    public function audit(Request $r)
    {
        $w = $this->w($r, 'access.owner');

        return $this->page($r, 'audit', ['items' => $this->repo->query($w, 'audit_events')->where('action_code', 'like', 'vendormaster.%')->orderByDesc('id')->paginate(30)]);
    }

    public function importPage(Request $r)
    {
        $this->w($r, 'mas-01.createVendor');

        return $this->page($r, 'import');
    }

    public function import(Request $r)
    {
        $w = $this->w($r, 'mas-01.createVendor');
        $r->validate(['file' => 'required|file|max:512|extensions:csv', 'confirm' => 'accepted']);
        $rows = $this->service->parseCsv($r->file('file')->getRealPath());
        $this->service->import($r, $w, $rows);

        return redirect()->route('vendormaster.index', $w->slug)->with('status', 'CSV batch committed.');
    }

    public function template(Request $r)
    {
        $this->w($r, 'mas-01.createVendor');

        return response()->streamDownload(function () {
            $f = fopen('php://output', 'w');
            fputcsv($f, S::CSV_HEADER, ',', '"', '');
            fclose($f);
        }, 'vendor-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function export(Request $r)
    {
        $w = $this->w($r, 'mas-01.listVendors');
        $rows = $this->repo->directory($w, $this->filters($r))->limit(config('vendormaster.export_rows') + 1)->get();
        abort_if($rows->count() > config('vendormaster.export_rows'), 422, 'Narrow the filters before exporting.');

        return response()->streamDownload(function () use ($rows) {
            $f = fopen('php://output', 'w');
            fputcsv($f, [...S::CSV_HEADER, 'status'], ',', '"', '');
            foreach ($rows as $v) {
                $a = $v->address_json ?? [];
                $t = $v->terms_json ?? [];
                $data = [$v->code, $v->legal_name, $v->display_name, $v->gstin, $a['line1'] ?? null, $a['line2'] ?? null, $a['city'] ?? null, $a['state'] ?? null, $a['postal_code'] ?? null, $t['payment_days'] ?? null, $v->status];
                fputcsv($f, array_map([S::class, 'safeCsv'], $data), ',', '"', '');
            }fclose($f);
        }, 'vendor-directory.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
