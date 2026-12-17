<?php

namespace App\Http\Controllers\Web;

use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use Illuminate\Http\Request;

final class VendorPortalController
{
    public function __construct(private VendorWorkspace $service) {}

    private function w(Request $r): object
    {
        return $r->attributes->get('vendorWorkspace');
    }

    private function page(Request $r, string $view, array $data = [])
    {
        return view('vendor.'.$view, $data + ['workspace' => $this->w($r)]);
    }

    public function dashboard(Request $r)
    {
        return $this->page($r, 'dashboard', ['metrics' => $this->service->metrics($this->w($r))]);
    }

    public function jobs(Request $r)
    {
        return $this->page($r, 'jobs', ['items' => $this->service->jobs($this->w($r))]);
    }

    public function job(Request $r, string $tenantSlug, string $vendorId, string $id)
    {
        return $this->page($r, 'job', $this->service->job($this->w($r), $id));
    }

    public function dispatches(Request $r)
    {
        return $this->page($r, 'dispatches', ['items' => $this->service->allocations($this->w($r))]);
    }

    public function receipt(Request $r, string $tenantSlug, string $vendorId, string $id)
    {
        return $this->page($r, 'receipt', ['item' => $this->service->allocation($this->w($r), $id)]);
    }

    public function report(Request $r, string $tenantSlug, string $vendorId, string $id)
    {
        $this->service->report($r, $this->w($r), $id, $r->validate(['quantity' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,6})?$/D'], 'reason' => 'nullable|string|max:500']));

        return back()->with('status', 'Receipt report submitted for manufacturer review. Stock balances are unchanged.');
    }

    public function profile(Request $r)
    {
        return $this->page($r, 'profile');
    }

    public function notifications(Request $r)
    {
        return $this->page($r, 'notifications', ['items' => $this->service->notifications($this->w($r))]);
    }
}
