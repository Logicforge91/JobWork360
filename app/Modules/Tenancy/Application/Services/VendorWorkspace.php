<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Inventory\Domain\Quantity;
use App\Modules\Tenancy\Infrastructure\Models\VendorReceiptReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VendorWorkspace
{
    public function list(int|string $user)
    {
        return DB::table('vendor_memberships as vm')
            ->join('tenant_memberships as m', fn ($j) => $j->on('m.id', '=', 'vm.membership_id')->on('m.tenant_id', '=', 'vm.tenant_id'))
            ->join('tenants as t', 't.id', '=', 'vm.tenant_id')
            ->join('vendors as v', fn ($j) => $j->on('v.id', '=', 'vm.vendor_id')->on('v.tenant_id', '=', 'vm.tenant_id'))
            ->join('vendor_contacts as c', fn ($j) => $j->on('c.id', '=', 'vm.contact_id')->on('c.vendor_id', '=', 'vm.vendor_id')->on('c.tenant_id', '=', 'vm.tenant_id'))
            ->join('users as u', 'u.id', '=', 'm.user_id')->whereColumn('c.email', 'u.email')
            ->where('m.user_id', $user)->where('m.status', 'active')->whereNull('m.revoked_at')->where('vm.status', 'active')->where('v.status', 'active')->where('t.status', 'active')->where('c.status', 'active')->where('u.status', 'active')
            ->select('t.slug', 't.legal_name', 'vm.tenant_id', 'vm.vendor_id', 'vm.id as vendor_membership_id', 'm.id as membership_id', 'v.display_name', 'c.name as contact_name', 'c.email as contact_email', 'c.phone')->get();
    }

    public function resolve(int|string $user, string $slug, string $vendor): object
    {
        return $this->list($user)->first(fn ($w) => $w->slug === $slug && (string) $w->vendor_id === $vendor) ?? abort(404);
    }

    private function jobsQuery(object $w)
    {
        return DB::table('job_orders as j')->where('j.tenant_id', $w->tenant_id)->where('j.vendor_id', $w->vendor_id)
            ->whereIn('j.status', ['approved', 'released', 'accepted', 'in_progress', 'partially_received', 'completed', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('job_revisions as r')->whereColumn('r.tenant_id', 'j.tenant_id')->whereColumn('r.job_id', 'j.id')->where('r.status', 'approved')->whereNotNull('r.approved_at'));
    }

    public function jobs(object $w)
    {
        return $this->jobsQuery($w)->leftJoin('document_numbers as n', fn ($j) => $j->on('n.id', '=', 'j.document_number_id')->on('n.tenant_id', '=', 'j.tenant_id'))->select('j.id', 'j.status', 'j.created_at', 'n.display_no')->orderByDesc('j.id')->paginate(20);
    }

    public function job(object $w, string $id): array
    {
        $job = $this->jobsQuery($w)->where('j.id', $id)->select('j.id', 'j.status')->first() ?? abort(404);
        $rev = DB::table('job_revisions')->where('tenant_id', $w->tenant_id)->where('job_id', $id)->where('status', 'approved')->whereNotNull('approved_at')->orderByDesc('revision_no')->first(['id', 'revision_no', 'due_date']);
        abort_unless($rev, 404);
        $lines = DB::table('job_revision_lines as l')->join('uoms as u', fn ($j) => $j->on('u.id', '=', 'l.uom_id')->on('u.tenant_id', '=', 'l.tenant_id'))->join('job_lines as jl', fn ($j) => $j->on('jl.id', '=', 'l.job_line_id')->on('jl.tenant_id', '=', 'l.tenant_id'))->where('jl.job_id', $id)->where('l.tenant_id', $w->tenant_id)->where('l.revision_id', $rev->id)->get(['l.description_snapshot', 'l.quantity', 'u.code as unit']);

        return compact('job', 'rev', 'lines');
    }

    private function allocationQuery(object $w)
    {
        return DB::table('dispatch_allocations as a')->join('dispatches as d', fn ($j) => $j->on('d.id', '=', 'a.dispatch_id')->on('d.tenant_id', '=', 'a.tenant_id'))
            ->joinSub($this->jobsQuery($w)->select('j.id', 'j.tenant_id'), 'j', fn ($j) => $j->on('j.id', '=', 'd.job_id')->on('j.tenant_id', '=', 'd.tenant_id'))
            ->join('uoms as u', fn ($j) => $j->on('u.id', '=', 'a.uom_id')->on('u.tenant_id', '=', 'a.tenant_id'))
            ->join('job_revision_lines as l', fn ($j) => $j->on('l.id', '=', 'a.revision_line_id')->on('l.tenant_id', '=', 'a.tenant_id')->on('l.revision_id', '=', 'd.revision_id'))
            ->join('job_revisions as jr', fn ($j) => $j->on('jr.id', '=', 'd.revision_id')->on('jr.tenant_id', '=', 'd.tenant_id')->on('jr.job_id', '=', 'd.job_id'))
            ->join('item_batches as batch', fn ($j) => $j->on('batch.id', '=', 'a.batch_id')->on('batch.tenant_id', '=', 'a.tenant_id'))
            ->whereNotNull('jr.approved_at')->where('a.tenant_id', $w->tenant_id)->where('d.status', 'posted')->whereNotNull('d.posted_at');
    }

    private function projection($q)
    {
        return $q->leftJoin('vendor_receipt_reports as r', fn ($j) => $j->on('r.dispatch_allocation_id', '=', 'a.id')->on('r.tenant_id', '=', 'a.tenant_id'))->select('a.id', 'a.quantity', 'a.uom_id', 'l.description_snapshot', 'batch.lot_no', 'u.code as unit', 'u.precision_digits', 'd.id as dispatch_id', 'd.job_id', 'd.movement_date', 'r.reported_qty', 'r.status as report_status');
    }

    public function allocations(object $w)
    {
        return $this->projection($this->allocationQuery($w))->orderByDesc('a.id')->paginate(20);
    }

    public function allocation(object $w, string $id): object
    {
        return $this->projection($this->allocationQuery($w)->where('a.id', $id))->first() ?? abort(404);
    }

    public function report(Request $r, object $w, string $id, array $input): void
    {
        DB::transaction(function () use ($r, $w, $id, $input) {
            DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first();
            abort_unless(app(SessionRegistry::class)->valid($r) && $r->session()->get('mfa_passed'), 403);
            $fresh = $this->resolve($r->user()->id, $w->slug, (string) $w->vendor_id);
            abort_unless((string) $fresh->vendor_membership_id === (string) $w->vendor_membership_id, 403);
            $this->allocation($fresh, $id);
            DB::table('dispatch_allocations')->where('tenant_id', $w->tenant_id)->where('id', $id)->lockForUpdate()->first();
            $a = $this->allocation($fresh, $id);
            abort_if($a->report_status !== null, 409, 'A report already exists. Contact the manufacturer for corrections.');
            abort_if(DB::table('dispatch_acknowledgements')->where('tenant_id', $w->tenant_id)->where('dispatch_allocation_id', $id)->exists(), 409, 'Allocation already acknowledged in the stock system.');
            $qty = $input['quantity'];
            // Managed allocations use exact pilot precision and recent MFA; old report-only workflow is unchanged.
            if (config('dispatch.enabled') && DB::table('managed_dispatch_workflows')->where('tenant_id', $w->tenant_id)->where('dispatch_id', $a->dispatch_id)->exists()) {
                abort_unless(time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('dispatch.write_mfa_minutes') * 60, 403, 'Complete MFA again.');
                $raw = DB::table('dispatch_allocations')->where('tenant_id', $w->tenant_id)->where('id', $id)->value('item_snapshot');
                $snapshot = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                try {
                    Quantity::units($qty, (int) $snapshot['precision']);
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
                }
            }

            $fraction = explode('.', $qty, 2)[1] ?? '';
            if (strlen(rtrim($fraction, '0')) > (int) $a->precision_digits) {
                throw ValidationException::withMessages(['quantity' => 'Quantity exceeds the unit precision.']);
            }
            if (bccomp($qty, (string) $a->quantity, 6) !== 0 && trim((string) ($input['reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['reason' => 'Explain any difference from the dispatched quantity.']);
            }
            $report = VendorReceiptReport::forceCreate(['tenant_id' => $w->tenant_id, 'dispatch_allocation_id' => $id, 'vendor_membership_id' => $w->vendor_membership_id, 'reported_qty' => $qty, 'expected_qty' => $a->quantity, 'uom_id' => $a->uom_id, 'reason' => $input['reason'] ?? null, 'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now()])->getKey();
            DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'action_code' => 'vendor.receipt.reported', 'resource_type' => 'vendor_receipt_report', 'resource_id' => $report, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
        }, 3);
    }

    public function metrics(object $w): array
    {
        return ['Assigned published jobs' => $this->jobsQuery($w)->count(), 'Posted allocations' => $this->allocationQuery($w)->count(), 'Reported allocations' => $this->allocationQuery($w)->join('vendor_receipt_reports as r',fn ($j) => $j->on('r.dispatch_allocation_id','=','a.id')->on('r.tenant_id','=','a.tenant_id'))->count()];
    }

    public function notifications(object $w)
    {
        return DB::table('notification_deliveries')->where('tenant_id',$w->tenant_id)->where('recipient_id',$w->membership_id)->when(Schema::hasTable('managed_notification_messages'),fn ($q) => $q->whereNotIn('id',DB::table('managed_notification_messages')->where('tenant_id',$w->tenant_id)->select('delivery_id')))->select('channel','status','created_at','delivered_at')->orderByDesc('id')->paginate(20);
    }
}
