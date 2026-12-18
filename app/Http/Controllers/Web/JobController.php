<?php

namespace App\Http\Controllers\Web;

use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Jobs\Application\JobService as S;
use App\Modules\Jobs\Infrastructure\JobRepository as Repo;
use Illuminate\Http\Request;

final class JobController
{
    public function __construct(private S $service, private Repo $repo) {}

    private function page(Request $r, string $name, array $data = [])
    {
        return view('jobs.'.$name, $data + ['workspace' => $r->attributes->get('manufacturerWorkspace'), 'grants' => $r->attributes->get('manufacturerGrants')]);
    }

    private function done(object $w, string $id, string $message)
    {
        return redirect()->route('jobs.show', [$w->slug, $id])->with('status', $message);
    }

    private function dates(): array
    {
        return ['planned_dispatch' => 'required|date_format:Y-m-d|after_or_equal:1000-01-01|before_or_equal:9999-12-31', 'due_date' => 'required|date_format:Y-m-d|after_or_equal:planned_dispatch|before_or_equal:9999-12-31', 'notes' => 'nullable|string|max:2000'];
    }

    private function lineRules(): array
    {
        return ['item_id' => ['required', S::ID], 'quantity' => ['required', 'regex:'.Q::PATTERN], 'billing_basis' => 'required|in:accepted,processed,dispatched'];
    }

    private function version(): array
    {
        return ['version' => 'required|integer|min:1|max:4294967295'];
    }

    public function index(Request $r)
    {
        $w = $this->service->authorize($r, 'job-01.listJobs');
        $i = $r->validate(['status' => 'nullable|in:draft,submitted,approved,rejected,accepted,in_progress,partially_received,completed,closed,cancelled', 'site_id' => ['nullable', S::ID], 'q' => ['nullable', S::ID]]);
        $q = $this->repo->orders($w);
        foreach (['status', 'site_id', 'q'] as $k) {
            if (! empty($i[$k])) {
                $q->where($k === 'q' ? 'id' : $k, $i[$k]);
            }
        }$items = $q->orderByDesc('id')->paginate(25)->withQueryString();
        $counts = [];
        foreach (['draft', 'submitted', 'approved', 'accepted', 'in_progress', 'closed'] as $state) {
            $counts[$state] = $this->repo->orders($w)->where('status', $state)->count();
        }

        return $this->page($r, 'index', ['items' => $items, 'counts' => $counts, 'choices' => $this->repo->choices($w)]);
    }

    public function create(Request $r)
    {
        $w = $this->service->authorize($r, 'job-01.createJob');

        return $this->page($r, 'create', ['choices' => $this->repo->choices($w)]);
    }

    public function store(Request $r)
    {
        $w = $this->service->authorize($r, 'job-01.createJob');
        $id = $this->service->create($r, $w, $r->validate($this->dates() + $this->lineRules() + ['site_id' => ['required', S::ID], 'vendor_id' => ['required', S::ID], 'process_id' => ['required', S::ID]]));

        return $this->done($w, $id, 'Draft job created.');
    }

    public function show(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'job-01.getJob');
        $job = $this->repo->order($w, $id);
        $rev = $this->repo->revision($w, $job);
        $lines = $this->repo->lines($w, $rev);
        $grants = $r->attributes->get('manufacturerGrants');
        $can = fn ($p) => S::can($grants, $p);
        $reservations = ($can('dsp-01.reserveDispatchStock') || $can('dsp-01.releaseReservation')) ? $this->repo->reservations($w, $rev)->orderByDesc('id')->get() : collect();
        $balances = $can('dsp-01.reserveDispatchStock') ? $this->repo->balances($w, $job)->orderBy('id')->limit(500)->get() : collect();
        $decisions = ($can('job-03.listVendorDecisions') || $can('job-03.reviewVendorDecision')) ? $this->repo->q($w, 'vendor_job_decisions')->where('revision_id', $rev->id)->orderByDesc('id')->get() : collect();
        $progress = $can('job-04.listJobProgress') ? $this->repo->q($w, 'job_progress_events')->where('job_id', $id)->orderByDesc('id')->limit(100)->get() : collect();
        $timeline = $can('job-01.getJobTimeline') ? $this->repo->q($w, 'audit_events')->where('resource_type', 'job_order')->where('resource_id', $id)->orderByDesc('id')->limit(100)->get() : collect();
        $revisions = $can('job-02.listJobRevisions') ? $this->repo->q($w, 'job_revisions')->where('job_id', $id)->orderByDesc('revision_no')->get() : collect();

        return $this->page($r, 'show', compact('job', 'rev', 'lines', 'reservations', 'balances', 'decisions', 'progress', 'timeline', 'revisions') + ['choices' => $this->repo->choices($w)]);
    }

    public function revision(Request $r, string $tenantSlug, string $id, string $revision)
    {
        $w = $this->service->authorize($r, 'job-02.getJobRevision');
        $job = $this->repo->order($w, $id);
        $rev = $this->repo->q($w, 'job_revisions')->where('job_id', $id)->where('id', $revision)->first() ?? abort(404);

        return $this->page($r, 'revision', ['job' => $job, 'rev' => $rev, 'lines' => $this->repo->lines($w, $rev)]);
    }

    public function edit(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'job-01.updateJob');

        return $this->done($w, $this->service->edit($r, $w, $id, $r->validate($this->version() + $this->dates())), 'Draft dates updated.');
    }

    public function line(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'job-01.updateJob');
        $mode = $r->validate(['mode' => 'required|in:add,update,remove'])['mode'];
        $rules = $this->version() + ['mode' => 'required|in:add,update,remove', 'line_id' => $mode === 'add' ? 'prohibited' : ['required', S::ID]];
        if ($mode === 'add') {
            $rules += $this->lineRules();
        } elseif ($mode === 'update') {
            $rules += array_diff_key($this->lineRules(), ['item_id' => true]);
        }

        return $this->done($w, $this->service->line($r, $w, $id, $r->validate($rules)), 'Draft lines updated.');
    }

    public function transition(Request $r, string $tenantSlug, string $id, string $action)
    {
        $p = match ($action) {
            'submit' => 'job-01.submitJob','approve' => 'job-01.approveJob','reject' => 'job-01.rejectJob','revise' => 'job-02.createJobRevision','cancel' => 'job-02.cancelJob',default => abort(404)
        };
        $w = $this->service->authorize($r, $p);
        $i = $r->validate($this->version() + ['reason' => 'required|string|max:500', 'confirm' => 'accepted']);

        return $this->done($w, $this->service->transition($r, $w, $id, $action, $i), 'Job workflow updated.');
    }

    public function reserve(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.reserveDispatchStock');

        return $this->done($w, $this->service->reserve($r, $w, $id, $r->validate($this->version() + ['line_id' => ['required', S::ID], 'balance_id' => ['required', S::ID], 'quantity' => ['required', 'regex:'.Q::PATTERN], 'confirm' => 'accepted'])), 'Stock reserved; physical quantity unchanged.');
    }

    public function release(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'dsp-01.releaseReservation');

        return $this->done($w, $this->service->release($r, $w, $id, $r->validate($this->version() + ['reservation_id' => ['required', S::ID], 'reason' => 'required|string|max:500'])), 'Reservation released.');
    }

    public function review(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->service->authorize($r, 'job-03.reviewVendorDecision');

        return $this->done($w, $this->service->review($r, $w, $id, $r->validate($this->version() + ['decision_id' => ['required', S::ID], 'reason' => 'required|string|max:500', 'confirm' => 'accepted'])), 'Vendor decision reviewed.');
    }

    public function vendorDecision(Request $r, string $tenantSlug, string $vendorId, string $id)
    {
        abort_unless(S::enabled(), 404);
        $w = $r->attributes->get('vendorWorkspace');
        $i = $r->validate(['revision_id' => ['required', S::ID], 'decision' => 'required|in:accept,reject,propose_date', 'reason' => 'required_unless:decision,accept|nullable|string|max:500', 'proposed_due_date' => 'required_if:decision,propose_date|exclude_unless:decision,propose_date|date_format:Y-m-d|after_or_equal:today|before_or_equal:9999-12-31']);
        $this->service->decision($r, $w, $id, $i);

        return back()->with('status', 'Decision sent for manufacturer review.');
    }

    public function vendorProgress(Request $r, string $tenantSlug, string $vendorId, string $id)
    {
        abort_unless(S::enabled(), 404);
        $w = $r->attributes->get('vendorWorkspace');
        $i = $r->validate(['revision_id' => ['required', S::ID], 'stage' => 'required|in:started,processing,ready_for_return,delayed', 'estimated_completion' => 'nullable|date_format:Y-m-d|after_or_equal:today|before_or_equal:9999-12-31', 'note' => 'required|string|max:500']);
        $this->service->progress($r, $w, $id, $i);

        return back()->with('status', 'Progress recorded; stock is unchanged.');
    }
}
