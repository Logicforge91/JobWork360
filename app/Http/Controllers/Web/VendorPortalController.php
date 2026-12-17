<?php

namespace App\Http\Controllers\Web;

use App\Modules\Jobs\Application\JobService;
use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class VendorPortalController
{
    public function __construct(private VendorWorkspace $service) {}

    private function w(Request $r): object
    {
        return $r->attributes->get('vendorWorkspace');
    }

    private function page(Request $r, string $view, array $data = [])
    {
        $workspace = $this->w($r);

        return view('vendor.'.$view, $data + [
            'workspace' => $workspace,
            'scope' => [$workspace->slug, $workspace->vendor_id],
        ]);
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
        $w = $this->w($r);
        $data = $this->service->job($w, $id);
        $managed = JobService::enabled() && in_array($data['job']->status, ['approved', 'accepted', 'in_progress'], true) && DB::table('managed_job_workflows')->where('tenant_id', $w->tenant_id)->where('job_id', $id)->exists();
        $decisions = $managed ? DB::table('vendor_job_decisions')->where('tenant_id', $w->tenant_id)->where('revision_id', $data['rev']->id)->get(['decision', 'review_status', 'proposed_due_date']) : collect();
        $progress = $managed ? DB::table('job_progress_events')->where('tenant_id', $w->tenant_id)->where('job_id', $id)->orderByDesc('id')->limit(50)->get(['stage', 'event_at', 'estimated_completion', 'note']) : collect();

        return $this->page($r, 'job', $data + compact('managed', 'decisions', 'progress'));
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
