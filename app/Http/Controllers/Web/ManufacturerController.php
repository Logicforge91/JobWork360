<?php

namespace App\Http\Controllers\Web;

use App\Modules\Tenancy\Application\Services\ManufacturerWorkspace;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Infrastructure\Models\OrganisationRecord;
use Illuminate\Http\Request;

final class ManufacturerController
{
    public function __construct(private ManufacturerWorkspace $service) {}

    private function w(Request $r): object
    {
        return $r->attributes->get('manufacturerWorkspace');
    }

    private function grants(Request $r)
    {
        return $r->attributes->get('manufacturerGrants');
    }

    private function page(Request $r, string $view, array $data = [])
    {
        $grants = $this->grants($r);

        return view('manufacturer.'.$view, $data + [
            'workspace' => $this->w($r),
            'grants' => $grants,
            'owner' => $grants->contains(TeamCatalogue::OWNER),
        ]);
    }

    private function listPage(Request $r, string $kind)
    {
        return $this->page($r, 'records', ['kind' => $kind, 'type' => OrganisationRecord::type($kind), 'items' => $this->service->records($this->w($r), $kind)]);
    }

    public function dashboard(Request $r)
    {
        $site = $r->validate(['site' => 'nullable|string|regex:/^[1-9][0-9]{0,19}$/D'])['site'] ?? null;

        return $this->page($r, 'dashboard', $this->service->dashboard($this->w($r), $this->grants($r), $site));
    }

    public function company(Request $r)
    {
        return $this->listPage($r, 'entities');
    }

    public function sites(Request $r)
    {
        return $this->listPage($r, 'sites');
    }

    public function warehouses(Request $r)
    {
        return $this->listPage($r, 'warehouses');
    }

    public function notifications(Request $r)
    {
        return $this->page($r, 'notifications', ['items' => $this->service->notifications($this->w($r))]);
    }

    public function settings(Request $r)
    {
        return $this->page($r, 'settings');
    }

    private function editor(Request $r, string $kind, ?string $id = null)
    {
        $w = $this->w($r);

        return $this->page($r, 'editor', ['kind' => $kind, 'type' => OrganisationRecord::type($kind), 'record' => $id ? $this->service->record($w, $kind, $id) : null, 'parents' => $this->service->parents($w, $kind)]);
    }

    public function create(Request $r, string $tenantSlug, string $kind)
    {
        return $this->editor($r, $kind);
    }

    public function edit(Request $r, string $tenantSlug, string $kind, string $id)
    {
        return $this->editor($r, $kind, $id);
    }

    private function persist(Request $r, string $kind, ?string $id = null)
    {
        $type = OrganisationRecord::type($kind);
        $rules = ['request_key' => 'required|uuid', 'reason' => 'required|string|min:3|max:500', 'name' => 'required|string|max:160'];
        if ($id === null) {
            $rules['code'] = 'required|string|max:32|regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/D';
            if ($type['parent']) {
                $rules['parent_id'] = ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/D', function ($a, $v, $fail) {
                    if (strlen($v) === 20 && strcmp($v, '18446744073709551615') > 0) {
                        $fail('Invalid identifier.');
                    }
                }];
            }
        } else {
            $rules['version'] = 'required|integer|min:1|max:4294967295';
        }
        if ($kind !== 'warehouses') {
            $rules += ['address' => 'nullable|string|max:250', 'city' => 'nullable|string|max:100', 'postal_code' => 'nullable|string|max:20'];
        }
        if ($kind === 'entities') {
            $rules['gstin'] = 'nullable|string|regex:/^[0-9]{2}[A-Za-z]{5}[0-9]{4}[A-Za-z][A-Za-z0-9]{3}$/D';
        }
        $this->service->save($r, $this->w($r), $kind, $r->validate($rules), $id);

        return redirect()->route('manufacturer.'.($kind === 'entities' ? 'company' : $kind), ['tenantSlug' => $this->w($r)->slug])->with('status', 'Organisation record saved.');
    }

    public function store(Request $r, string $tenantSlug, string $kind)
    {
        return $this->persist($r, $kind);
    }

    public function update(Request $r, string $tenantSlug, string $kind, string $id)
    {
        return $this->persist($r, $kind, $id);
    }
}
