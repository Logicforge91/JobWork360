<?php

namespace App\Modules\Jobs\Application;

use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Inventory\Infrastructure\InventoryRepository;
use App\Modules\Jobs\Infrastructure\JobRepository as Repo;
use App\Modules\Notifications\Application\NotificationOutbox;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class JobService
{
    public const OWNER = TeamCatalogue::OWNER;

    public const ID = 'regex:/^[1-9][0-9]{0,18}$/D';

    public function __construct(private Repo $repo, private InventoryRepository $inventory, private WorkspaceAccess $access, private SessionRegistry $sessions, private VendorWorkspace $vendors) {}

    public static function can($grants, string $p): bool
    {
        return $grants->contains(self::OWNER) || $grants->contains('tenant.'.$p);
    }

    public static function enabled(): bool
    {
        return config('jobs.enabled') && config('inventory.enabled') && config('vendormaster.enabled');
    }

    public function authorize(Request $r, string $p): object
    {
        abort_unless(self::enabled(), 404);
        abort_unless(self::can($r->attributes->get('manufacturerGrants'), $p), 403);

        return $r->attributes->get('manufacturerWorkspace');
    }

    private function q(object $w, string $t)
    {
        return $this->repo->q($w, $t);
    }

    private function active(object $w, string $t, $id): object
    {
        return $this->q($w, $t)->where('id', $id)->where('status', 'active')->first() ?? abort(404);
    }

    private function checkSession(Request $r, object $w): void
    {
        abort_unless(DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('jobs.write_mfa_minutes') * 60, 403, 'Sign in and complete MFA again.');
    }

    private function audit(Request $r, object $w, object $job, string $action, ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $job->site_id, 'action_code' => 'job.'.$action, 'resource_type' => 'job_order', 'resource_id' => $job->id, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    private function write(Request $r, object $w, string $permission, string $op, array $i, ?string $id, \Closure $fn, bool $vendor = false): string
    {
        return DB::transaction(function () use ($r, $w, $permission, $op, $i, $id, $fn, $vendor) {
            $this->checkSession($r, $w);
            if ($vendor) {
                $fresh = $this->vendors->resolve($r->user()->id, $w->slug, (string) $w->vendor_id);
                abort_unless((string) $fresh->vendor_membership_id === (string) $w->vendor_membership_id, 403);
                $job = $this->vendorOrder($fresh, $id);
            } else {
                $fresh = $this->access->resolve($r->user()->id, $w->slug);
                abort_unless((string) $fresh->membership_id === (string) $w->membership_id && self::can($this->access->permissions($w->tenant_id, $w->membership_id), $permission), 403);
                $job = $id ? $this->repo->order($fresh, $id) : null;
                if (! $id) {
                    abort_unless(in_array((string) $i['site_id'], array_map('strval', $this->inventory->sites($fresh)), true), 404);
                }
            }
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $op = 'job.'.$op.'.'.($id ?? 'new');
            $hash = hash('sha256', json_encode($i, JSON_THROW_ON_ERROR));
            $old = $this->q($w, 'idempotency_requests')->where('membership_id', $w->membership_id)->where('operation', $op)->where('request_key', $key)->lockForUpdate()->first();
            if ($old) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key reused.');

                return (string) $old->result_id;
            }
            $result = $fn($fresh, $job);
            DB::table('idempotency_requests')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'job_order', 'result_id' => $result, 'expires_at' => now()->addDays(7)]);

            return (string) $result;
        }, 3);
    }

    private function scope(object $w, object $job): void
    {
        $site = $this->active($w, 'sites', $job->site_id);
        $this->active($w, 'legal_entities', $site->legal_entity_id);
        $this->active($w, 'vendors', $job->vendor_id);
        $this->active($w, 'processes', $job->process_id);
        abort_unless($this->q($w, 'vendor_capabilities')->where('vendor_id', $job->vendor_id)->where('process_id', $job->process_id)->where('status', 'active')->exists(), 409, 'Active vendor process capability required.');
    }

    private function positive(string $qty, int $precision = 6): int
    {
        try {
            $n = Q::units($qty, $precision);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }
        abort_unless($n > 0, 422, 'Positive quantity required.');

        return $n;
    }

    private function rate(object $w, object $job, object $item, string $basis): object
    {
        $this->active($w, 'uoms', $item->base_uom_id);
        $rates = $this->q($w, 'vendor_rates')->where('vendor_id', $job->vendor_id)->where('item_id', $item->id)->where('process_id', $job->process_id)->where('uom_id', $item->base_uom_id)->where('billing_basis', $basis)->where('currency', 'INR')->where('status', 'approved')->whereNotNull('approved_by')->where('effective_from', '<=', now())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', now()))->limit(2)->get();
        abort_unless($rates->count() === 1, 409, 'Exactly one effective approved INR base-unit rate is required.');

        return $rates->first();
    }

    private function commercial(object $w, object $job, object $item, string $basis, string $qty): array
    {
        $n = $this->positive($qty, (int) $item->precision_digits);
        $rate = $this->rate($w, $job, $item, $basis);

        return ['uom_id' => $item->base_uom_id, 'quantity' => Q::decimal($n), 'base_quantity' => Q::decimal($n), 'rate_id' => $rate->id, 'unit_rate' => $rate->unit_rate, 'billing_uom_id' => $rate->uom_id, 'billing_basis' => $basis, 'currency' => 'INR', 'description_snapshot' => $item->description, 'rate_snapshot' => json_encode(['rate_id' => (string) $rate->id, 'version' => $rate->version, 'unit_rate' => (string) $rate->unit_rate, 'billing_basis' => $basis, 'currency' => 'INR', 'effective_from' => $rate->effective_from, 'effective_to' => $rate->effective_to], JSON_THROW_ON_ERROR)];
    }

    private function append(object $w, object $job, object $rev, array $i): void
    {
        abort_if($this->q($w, 'job_revision_lines')->where('revision_id', $rev->id)->count() >= 50, 422, 'Maximum 50 job lines.');
        $item = $this->active($w, 'items', $i['item_id']);
        $data = $this->commercial($w, $job, $item, $i['billing_basis'], $i['quantity']);
        $line = DB::table('job_lines')->insertGetId(['tenant_id' => $w->tenant_id, 'job_id' => $job->id, 'line_no' => (int) $this->q($w, 'job_lines')->where('job_id', $job->id)->max('line_no') + 1, 'item_id' => $item->id]);
        DB::table('job_revision_lines')->insert($data + ['tenant_id' => $w->tenant_id, 'revision_id' => $rev->id, 'job_line_id' => $line]);
    }

    private function version(object $job, array $i): void
    {
        abort_unless((string) $job->row_version === (string) $i['version'], 409, 'Job changed. Reload.');
    }

    private function bump(object $w, object $job, ?string $status = null): void
    {
        $data = ['row_version' => DB::raw('row_version+1'), 'updated_at' => now()];
        if ($status !== null) {
            $data['status'] = $status;
        }
        $this->q($w, 'job_orders')->where('id', $job->id)->update($data);
    }

    private function revStatus(object $w, object $rev, string $status, array $extra = []): void
    {
        $this->q($w, 'job_revisions')->where('id', $rev->id)->update($extra + ['status' => $status, 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
    }

    private function noDispatch(object $w, object $job): void
    {
        abort_if($this->q($w, 'dispatches')->where('job_id', $job->id)->exists(), 409, 'Dispatch exists; use a reviewed downstream workflow.');
    }

    private function reservationDispatchGuard(object $w, object $job): void
    {
        if (! config('dispatch.enabled')) {
            $this->noDispatch($w, $job);

            return;
        }
        abort_if($this->q($w, 'dispatches')->where('job_id', $job->id)->whereNotIn('id', $this->q($w, 'managed_dispatch_workflows')->select('dispatch_id'))->exists(), 409, 'Legacy dispatch exists; reconcile first.');
    }

    public function create(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'job-01.createJob', 'create', $i, null, function ($w) use ($r, $i) {
            abort_unless(in_array((string) $i['site_id'], array_map('strval', $this->inventory->sites($w)), true), 404);
            $draft = (object) ['site_id' => $i['site_id'], 'vendor_id' => $i['vendor_id'], 'process_id' => $i['process_id']];
            $this->scope($w, $draft);
            $id = DB::table('job_orders')->insertGetId((array) $draft + ['tenant_id' => $w->tenant_id, 'created_by' => $w->membership_id]);
            DB::table('managed_job_workflows')->insert(['tenant_id' => $w->tenant_id, 'job_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $job = $this->repo->order($w, (string) $id);
            $rid = DB::table('job_revisions')->insertGetId(['tenant_id' => $w->tenant_id, 'job_id' => $id, 'revision_no' => 1, 'created_by' => $w->membership_id, 'due_date' => $i['due_date'], 'planned_dispatch' => $i['planned_dispatch'], 'notes' => $i['notes'] ?? null]);
            $this->append($w, $job, (object) ['id' => $rid], $i);
            $this->audit($r, $w, $job, 'created');

            return $id;
        });
    }

    public function edit(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'job-01.updateJob', 'edit', $i, $id, function ($w, $job) use ($r, $i) {
            $this->version($job, $i);
            $rev = $this->repo->revision($w, $job);
            if ($rev->revision_no > 1) {
                abort_unless(self::can($this->access->permissions($w->tenant_id, $w->membership_id), 'job-02.updateJobRevision'), 403);
            }abort_unless($job->status === 'draft' && $rev->status === 'draft', 409);
            abort_unless((string) $rev->created_by === (string) $w->membership_id, 403, 'Only the revision maker may edit.');
            $this->scope($w, $job);
            $this->q($w, 'job_revisions')->where('id', $rev->id)->update(['due_date' => $i['due_date'], 'planned_dispatch' => $i['planned_dispatch'], 'notes' => $i['notes'] ?? null, 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
            $this->bump($w, $job);
            $this->audit($r, $w, $job, 'edited');

            return $job->id;
        });
    }

    public function line(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'job-01.updateJob', 'line', $i, $id, function ($w, $job) use ($r, $i) {
            $this->version($job, $i);
            $rev = $this->repo->revision($w, $job);
            if ($rev->revision_no > 1) {
                abort_unless(self::can($this->access->permissions($w->tenant_id, $w->membership_id), 'job-02.updateJobRevision'), 403);
            }abort_unless($job->status === 'draft' && $rev->status === 'draft', 409);
            abort_unless((string) $rev->created_by === (string) $w->membership_id, 403, 'Only the revision maker may edit.');
            $this->scope($w, $job);
            if (empty($i['line_id'])) {
                $this->append($w, $job, $rev, $i);
            } else {
                $line = $this->q($w, 'job_revision_lines')->where('revision_id', $rev->id)->where('id', $i['line_id'])->first() ?? abort(404);
                if ($i['mode'] === 'remove') {
                    abort_unless($this->repo->lines($w, $rev)->count() > 1, 422, 'Keep at least one line.');
                    $this->q($w, 'job_revision_lines')->where('id', $line->id)->delete();
                } else {
                    $stable = $this->q($w, 'job_lines')->where('job_id', $job->id)->where('id', $line->job_line_id)->first() ?? abort(404);
                    $item = $this->active($w, 'items', $stable->item_id);
                    $this->q($w, 'job_revision_lines')->where('id', $line->id)->update($this->commercial($w, $job, $item, $i['billing_basis'], $i['quantity']) + ['updated_at' => now()]);
                }
            }
            $this->bump($w, $job);
            $this->audit($r, $w, $job, 'line.changed');

            return $job->id;
        });
    }

    public function transition(Request $r, object $w, string $id, string $action, array $i): string
    {
        $permission = match ($action) {
            'submit' => 'job-01.submitJob','approve' => 'job-01.approveJob','reject' => 'job-01.rejectJob','revise' => 'job-02.createJobRevision','cancel' => 'job-02.cancelJob'
        };

        return $this->write($r, $w, $permission, $action, $i, $id, function ($w, $job) use ($r, $action, $i) {
            $this->version($job, $i);
            $rev = $this->repo->revision($w, $job);
            $this->noDispatch($w, $job);
            if ($rev->revision_no > 1 && in_array($action, ['submit', 'approve'], true)) {
                abort_unless(self::can($this->access->permissions($w->tenant_id, $w->membership_id), $action === 'submit' ? 'job-02.submitJobRevision' : 'job-02.approveJobRevision'), 403);
            }
            if ($action === 'submit') {
                abort_unless($job->status === 'draft' && $rev->status === 'draft', 409);
                abort_unless((string) $rev->created_by === (string) $w->membership_id, 403, 'Only the revision maker may submit.');
            }
            if ($action === 'approve') {
                abort_unless($job->status === 'submitted' && $rev->status === 'submitted', 409);
            }
            if (in_array($action, ['submit', 'approve'], true)) {
                $this->scope($w, $job);
                abort_unless($rev->due_date >= now()->toDateString() && $rev->planned_dispatch <= $rev->due_date, 422, 'Review job dates.');
                $lines = $this->repo->lines($w, $rev);
                abort_if($lines->isEmpty(), 422, 'At least one line required.');
                foreach ($lines as $line) {
                    $stable = $this->q($w, 'job_lines')->where('job_id', $job->id)->where('id', $line->job_line_id)->first() ?? abort(409);
                    $item = $this->active($w, 'items', $stable->item_id);
                    $data = $this->commercial($w, $job, $item, $line->billing_basis, (string) $line->quantity);
                    if ($action === 'submit') {
                        $this->q($w, 'job_revision_lines')->where('id', $line->id)->update($data + ['updated_at' => now()]);
                    } else {
                        abort_unless((string) $line->rate_id === (string) $data['rate_id'] && bccomp((string) $line->unit_rate, (string) $data['unit_rate'], 8) === 0, 409, 'Rate changed; reject and revise before approval.');
                    }
                }
            }
            if ($action === 'submit') {
                abort_unless($job->status === 'draft' && $rev->status === 'draft', 409);
                $this->revStatus($w, $rev, 'submitted');
                $this->bump($w, $job, 'submitted');
            } elseif (in_array($action, ['approve', 'reject'], true)) {
                abort_unless($job->status === 'submitted' && $rev->status === 'submitted', 409);
                abort_unless((string) $rev->created_by !== (string) $w->membership_id, 403, 'A different maker/checker is required.');
                abort_if($this->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists(), 409, 'Configured approval policies require a reviewed policy engine before this pilot can approve or reject.');
                $next = $action === 'approve' ? 'approved' : 'rejected';
                $extra = $action === 'approve' ? ['approved_by' => $w->membership_id, 'approved_at' => now(), 'terms_snapshot' => $this->active($w, 'vendors', $job->vendor_id)->terms_json] : [];
                $this->revStatus($w, $rev, $next, $extra);
                $this->bump($w, $job, $next);
                DB::table('approval_actions')->insert(['tenant_id' => $w->tenant_id, 'actor_id' => $w->membership_id, 'target_type' => 'job_revision', 'target_id' => $rev->id, 'decision' => $next, 'reason' => $i['reason'], 'decided_at' => now(), 'correlation_id' => (string) Str::uuid()]);
            } elseif ($action === 'revise') {
                abort_unless(in_array($job->status, ['rejected', 'approved'], true), 409, 'Only rejected or pre-acceptance approved jobs may be revised.');
                abort_if($this->q($w, 'vendor_job_decisions')->where('revision_id', $rev->id)->where('review_status', 'pending')->exists(), 409, 'Review vendor decision first.');
                $this->releaseAll($w, $rev);
                if ($rev->status === 'approved') {
                    $this->revStatus($w, $rev, 'superseded');
                }
                $rid = DB::table('job_revisions')->insertGetId(['tenant_id' => $w->tenant_id, 'job_id' => $job->id, 'revision_no' => $rev->revision_no + 1, 'created_by' => $w->membership_id, 'planned_dispatch' => $rev->planned_dispatch, 'due_date' => $rev->due_date, 'notes' => $rev->notes, 'reason' => $i['reason']]);
                foreach ($this->repo->lines($w, $rev) as $line) {
                    $copy = (array) $line;
                    unset($copy['id'],$copy['created_at'],$copy['updated_at']);
                    $copy['revision_id'] = $rid;
                    DB::table('job_revision_lines')->insert($copy);
                }
                $this->bump($w, $job, 'draft');
            } else {
                abort_unless(in_array($job->status, ['draft', 'submitted', 'rejected', 'approved', 'accepted'], true), 409, 'Job cannot be cancelled in its current state.');
                $this->releaseAll($w, $rev);
                $this->revStatus($w, $rev, 'cancelled');
                $this->bump($w, $job, 'cancelled');
            }
            $this->audit($r, $w, $job, $action, $i['reason'] ?? null);
            if ($action === 'approve') {
                NotificationOutbox::record($w, 'job_approved', 'job_order', $job->id, (string) $rev->id);
            }

return $job->id;
        });
    }

    private function releaseOne(object $w, object $row): void
    {
        abort_unless($row->status === 'active', 409, 'Reservation already released.');
        $balance = $this->q($w, 'stock_balances')->where('id', $row->balance_id)->lockForUpdate()->first() ?? abort(409);
        $remain = Q::units((string) $balance->reserved_qty) - Q::units((string) $row->quantity);
        abort_if($remain < 0, 409, 'Reservation projection inconsistent.');
        $this->q($w, 'stock_balances')->where('id', $balance->id)->update(['reserved_qty' => Q::decimal($remain), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
        $this->q($w, 'stock_reservations')->where('id', $row->id)->update(['status' => 'released', 'released_at' => now(), 'updated_at' => now()]);
    }

    private function releaseAll(object $w, object $rev): void
    {
        foreach ($this->repo->reservations($w, $rev)->where('status', 'active')->orderBy('id')->lockForUpdate()->get() as $row) {
            $this->releaseOne($w, $row);
        }
    }

    public function reserve(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.reserveDispatchStock', 'reserve', $i, $id, function ($w, $job) use ($r, $i) {
            $this->version($job, $i);
            $this->reservationDispatchGuard($w, $job);
            $this->scope($w, $job);
            $rev = $this->repo->revision($w, $job);
            abort_unless(in_array($job->status, config('dispatch.enabled') ? ['approved', 'accepted', 'in_progress'] : ['approved', 'accepted'], true) && $rev->status === 'approved', 409);
            $line = $this->q($w, 'job_revision_lines')->where('revision_id', $rev->id)->where('id', $i['line_id'])->first() ?? abort(404);
            $stable = $this->q($w, 'job_lines')->where('job_id', $job->id)->where('id', $line->job_line_id)->first() ?? abort(404);
            $item = $this->active($w, 'items', $stable->item_id);
            $balance = $this->repo->balances($w, $job)->where('id', $i['balance_id'])->lockForUpdate()->first() ?? abort(404);
            $batch = $this->active($w, 'item_batches', $balance->batch_id);
            abort_unless((string) $batch->item_id === (string) $item->id, 422, 'Batch does not match material.');
            $loc = $this->active($w, 'stock_locations', $balance->location_id);
            $warehouse = $this->active($w, 'warehouses', $loc->warehouse_id);
            $site = $this->active($w, 'sites', $job->site_id);
            abort_unless((string) $warehouse->site_id === (string) $job->site_id && (string) $loc->legal_entity_id === (string) $site->legal_entity_id, 409, 'Location mismatch.');
            $qty = $this->positive($i['quantity'], (int) $item->precision_digits);
            $reserved = Q::units((string) $balance->reserved_qty);
            $total = Q::units((string) $this->repo->reservations($w, $rev)->where('job_revision_line_id', $line->id)->where('status', 'active')->sum('quantity'));
            $posted = config('dispatch.enabled') ? Q::units((string) $this->q($w, 'dispatch_allocations')->where('revision_line_id', $line->id)->whereIn('dispatch_id', $this->q($w, 'dispatches')->where('status', 'posted')->select('id'))->sum('base_quantity')) : 0;
            abort_unless($reserved + $qty <= Q::units((string) $balance->quantity) && $posted + $total + $qty <= Q::units((string) $line->base_quantity), 409, 'Insufficient available stock or order quantity exceeded.');
            DB::table('stock_reservations')->insert(['tenant_id' => $w->tenant_id, 'job_revision_line_id' => $line->id, 'balance_id' => $balance->id, 'quantity' => Q::decimal($qty)]);
            $this->q($w, 'stock_balances')->where('id', $balance->id)->update(['reserved_qty' => Q::decimal($reserved + $qty), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
            $this->bump($w, $job);
            $this->audit($r, $w, $job, 'reserved');

            return $job->id;
        });
    }

    public function release(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.releaseReservation', 'release', $i, $id, function ($w, $job) use ($r, $i) {
            $this->version($job, $i);
            $this->reservationDispatchGuard($w, $job);
            $rev = $this->repo->revision($w, $job);
            $row = $this->repo->reservations($w, $rev)->where('id', $i['reservation_id'])->lockForUpdate()->first() ?? abort(404);
            if (config('dispatch.enabled')) {
                abort_if($this->q($w, 'dispatch_allocations')->where('reservation_id', $row->id)->whereIn('dispatch_id', $this->q($w, 'dispatches')->where('status', 'draft')->select('id'))->exists(), 409, 'Remove the draft allocation first.');
            }$this->releaseOne($w, $row);
            $this->bump($w, $job);
            $this->audit($r, $w, $job, 'reservation.released', $i['reason']);

            return $job->id;
        });
    }

    public function vendorOrder(object $w, string $id): object
    {
        abort_unless(self::enabled(), 404);

        return $this->q($w, 'job_orders')->where('id', $id)->where('vendor_id', $w->vendor_id)->whereIn('id', $this->q($w, 'managed_job_workflows')->select('job_id'))->whereIn('status', ['approved', 'accepted', 'in_progress'])->first() ?? abort(404);
    }

    public function decision(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, '', 'vendor-decision', $i, $id, function ($w, $job) use ($r, $i) {
            $rev = $this->repo->revision($w, $job);
            abort_unless($job->status === 'approved' && $rev->status === 'approved' && (string) $rev->id === (string) $i['revision_id'], 409, 'Revision changed.');
            abort_if($this->q($w, 'vendor_job_decisions')->where('revision_id', $rev->id)->exists(), 409, 'Decision already submitted.');
            DB::table('vendor_job_decisions')->insert(['tenant_id' => $w->tenant_id, 'revision_id' => $rev->id, 'vendor_membership_id' => $w->vendor_membership_id, 'decision' => $i['decision'], 'reason' => $i['reason'] ?? null, 'proposed_due_date' => $i['proposed_due_date'] ?? null, 'decided_at' => now()]);
            $this->audit($r, $w, $job, 'vendor.decision', $i['reason'] ?? null);

            return $job->id;
        }, true);
    }

    public function review(Request $r,object $w,string $id,array $i): string
    {
        return $this->write($r,$w,'job-03.reviewVendorDecision','review',$i,$id,function ($w,$job) use ($r,$i) {
            $this->version($job,$i);
            $rev = $this->repo->revision($w,$job);
            abort_unless($job->status === 'approved' && $rev->status === 'approved',409);
            $row = $this->q($w,'vendor_job_decisions')->where('revision_id',$rev->id)->where('id',$i['decision_id'])->where('review_status','pending')->first() ?? abort(404);
            $this->q($w,'vendor_job_decisions')->where('id',$row->id)->update(['review_status' => 'reviewed', 'reviewed_by' => $w->membership_id, 'updated_at' => now()]);
            $next = $row->decision === 'accept' ? 'accepted' : null;
            $this->bump($w,$job,$next);
            $this->audit($r,$w,$job,'vendor.review',$i['reason']);

            return $job->id;
        });
    }

    public function progress(Request $r,object $w,string $id,array $i): string
    {
        return $this->write($r,$w,'','vendor-progress',$i,$id,function ($w,$job) use ($r,$i) {
            $rev = $this->repo->revision($w,$job);
            abort_unless(in_array($job->status,['accepted', 'in_progress'],true) && $rev->status === 'approved' && (string) $rev->id === (string) $i['revision_id'],409);
            DB::table('job_progress_events')->insert(['tenant_id' => $w->tenant_id, 'job_id' => $job->id, 'vendor_membership_id' => $w->vendor_membership_id, 'stage' => $i['stage'], 'event_at' => now(), 'estimated_completion' => $i['estimated_completion'] ?? null, 'note' => $i['note'] ?? null]);
            $this->bump($w,$job,'in_progress');
            $this->audit($r,$w,$job,'vendor.progress');

            return $job->id;
        },true);
    }
}
