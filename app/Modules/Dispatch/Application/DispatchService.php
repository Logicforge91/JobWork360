<?php

namespace App\Modules\Dispatch\Application;

use App\Modules\Dispatch\Infrastructure\DispatchRepository as Repo;
use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Inventory\Infrastructure\InventoryRepository;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Jobs\Infrastructure\JobRepository;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DispatchService
{
    public const ID = JobService::ID;

    public function __construct(private Repo $repo, private JobRepository $jobs, private InventoryRepository $inventory, private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    public static function enabled(): bool
    {
        return config('dispatch.enabled') && JobService::enabled();
    }

    public function authorize(Request $r, string $p): object
    {
        abort_unless(self::enabled(), 404);
        abort_unless(JobService::can($r->attributes->get('manufacturerGrants'), $p), 403);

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

    private function units($qty, int $precision = 6): int
    {
        try {
            return Q::units((string) $qty, $precision);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }

    private function same($a, $b): bool
    {
        return (string) $a === (string) $b;
    }

    private function audit(Request $r, object $w, object $job, $id, string $op, ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $job->site_id, 'action_code' => 'dispatch.'.$op, 'resource_type' => 'dispatch', 'resource_id' => $id, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    private function write(Request $r, object $w, string $p, string $op, array $i, ?string $id, \Closure $fn): string
    {
        return DB::transaction(function () use ($r, $w, $p, $op, $i, $id, $fn) {
            abort_unless(self::enabled() && DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
            abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('dispatch.write_mfa_minutes') * 60, 403, 'Sign in and complete MFA again.');
            $w2 = $this->access->resolve($r->user()->id, $w->slug);
            abort_unless($this->same($w->membership_id, $w2->membership_id) && JobService::can($this->access->permissions($w2->tenant_id, $w2->membership_id), $p), 403);
            $d = $id ? $this->repo->get($w2, $id) : null;
            $job = $this->jobs->order($w2, (string) ($d->job_id ?? $i['job_id']));
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $op = 'dispatch.'.$op.'.'.($id ?? 'new');
            $hash = hash('sha256', json_encode($i, JSON_THROW_ON_ERROR));
            $old = $this->q($w2, 'idempotency_requests')->where('membership_id', $w2->membership_id)->where('operation', $op)->where('request_key', $key)->first();
            if ($old) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key reused.');

                return (string) $old->result_id;
            }
            $result = $fn($w2, $job, $d);
            DB::table('idempotency_requests')->insert(['tenant_id' => $w2->tenant_id, 'membership_id' => $w2->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'dispatch', 'result_id' => $result, 'expires_at' => now()->addDays(7)]);

            return (string) $result;
        }, 3);
    }

    private function checked(object $w, object $job, object $d): array
    {
        $rev = $this->jobs->revision($w, $job);
        abort_unless(in_array($job->status, ['accepted', 'in_progress'], true) && $rev->status === 'approved' && $rev->approved_at && $this->same($rev->id, $d->revision_id), 409, 'Current accepted approved revision required.');
        $site = $this->active($w, 'sites', $job->site_id);
        $entity = $this->active($w, 'legal_entities', $site->legal_entity_id);
        $vendor = $this->active($w, 'vendors', $job->vendor_id);
        $this->active($w, 'processes', $job->process_id);
        abort_unless($this->q($w, 'vendor_capabilities')->where('vendor_id', $job->vendor_id)->where('process_id', $job->process_id)->where('status', 'active')->exists(), 409, 'Active vendor capability required.');
        $wh = $this->active($w, 'warehouses', $d->warehouse_id);
        abort_unless($this->same($wh->site_id, $site->id), 404);

        return compact('rev', 'site', 'entity', 'vendor', 'wh');
    }

    private function guard(object $d, array $i, string $status): void
    {
        abort_unless($d->status === $status && $this->same($d->row_version, $i['version']), 409, 'Dispatch changed; reload.');
    }

    private function bump(object $w, object $d, array $extra = []): void
    {
        $this->q($w, 'dispatches')->where('id', $d->id)->update($extra + ['row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
    }

    private function jobBump(object $w, object $job): void
    {
        $this->q($w, 'job_orders')->where('id', $job->id)->update(['row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
    }

    public function create(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.createDispatch', 'create', $i, null, function ($w, $job) use ($r, $i) {
            abort_unless($this->same($job->row_version, $i['job_version']), 409, 'Job changed; reload.');
            $rev = $this->jobs->revision($w, $job);
            $this->checked($w, $job, (object) ['revision_id' => $rev->id, 'warehouse_id' => $i['warehouse_id']]);
            $id = DB::table('dispatches')->insertGetId(['tenant_id' => $w->tenant_id, 'job_id' => $job->id, 'revision_id' => $rev->id, 'warehouse_id' => $i['warehouse_id'], 'external_ref' => $i['external_ref'] ?? null, 'transporter_json' => json_encode(['name' => $i['transporter'] ?? null, 'vehicle' => $i['vehicle'] ?? null], JSON_THROW_ON_ERROR)]);
            DB::table('managed_dispatch_workflows')->insert(['tenant_id' => $w->tenant_id, 'dispatch_id' => $id, 'created_by' => $w->membership_id, 'created_at' => now(), 'updated_at' => now()]);
            $this->jobBump($w, $job);
            $this->audit($r, $w, $job, $id, 'created');

            return $id;
        });
    }

    private function reservation(object $w, object $job, object $d, $rid): array
    {
        $res = $this->q($w, 'stock_reservations')->where('id', $rid)->lockForUpdate()->first() ?? abort(404);
        $line = $this->q($w, 'job_revision_lines')->where('revision_id', $d->revision_id)->where('id', $res->job_revision_line_id)->first() ?? abort(404);
        abort_unless($res->status === 'active' && ($res->expires_at === null || $res->expires_at > now()->format('Y-m-d H:i:s.u')), 409, 'Reservation is unavailable.');
        $stable = $this->q($w, 'job_lines')->where('id', $line->job_line_id)->where('job_id', $job->id)->first() ?? abort(409);
        $item = $this->active($w, 'items', $stable->item_id);
        $balance = $this->q($w, 'stock_balances')->where('id', $res->balance_id)->lockForUpdate()->first() ?? abort(409);
        $loc = $this->active($w, 'stock_locations', $balance->location_id);
        $site = $this->active($w, 'sites', $job->site_id);
        $batch = $this->active($w, 'item_batches', $balance->batch_id);
        $this->active($w, 'uoms', $line->uom_id);
        abort_unless($this->same($loc->site_id, $job->site_id) && $this->same($loc->legal_entity_id, $site->legal_entity_id) && $this->same($loc->warehouse_id, $d->warehouse_id) && $loc->bucket === 'warehouse_available' && $loc->vendor_id === null, 404);
        abort_unless($this->same($item->id, $batch->item_id) && $this->same($item->base_uom_id, $line->uom_id), 409, 'Material or unit changed.');
        $qty = $this->units($res->quantity, (int) $item->precision_digits);
        abort_unless($qty > 0 && $qty <= $this->units($balance->reserved_qty) && $this->units($balance->reserved_qty) <= $this->units($balance->quantity), 409, 'Invalid reservation balance.');

        return compact('res', 'line', 'stable', 'item', 'balance', 'loc', 'batch', 'qty');
    }

    public function allocate(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.updateDispatch', 'allocate', $i, $id, function ($w, $job, $d) use ($r, $i) {
            $this->guard($d, $i, 'draft');
            $this->checked($w, $job, $d);
            abort_if($this->repo->allocations($w, $d)->count() >= 50, 422, 'Maximum 50 allocations.');
            abort_if($this->repo->usedReservations($w)->where('reservation_id', $i['reservation_id'])->exists(), 409, 'Reservation already allocated.');
            $x = $this->reservation($w, $job, $d, $i['reservation_id']);
            DB::table('dispatch_allocations')->insert(['tenant_id' => $w->tenant_id, 'dispatch_id' => $d->id, 'revision_line_id' => $x['line']->id, 'reservation_id' => $x['res']->id, 'batch_id' => $x['batch']->id, 'uom_id' => $x['line']->uom_id, 'quantity' => Q::decimal($x['qty']), 'base_quantity' => Q::decimal($x['qty']), 'factor_to_base' => '1.00000000', 'item_snapshot' => json_encode(['sku' => $x['item']->sku, 'description' => $x['line']->description_snapshot, 'lot' => $x['batch']->lot_no, 'precision' => (int) $x['item']->precision_digits, 'unit' => $this->active($w, 'uoms', $x['line']->uom_id)->code], JSON_THROW_ON_ERROR)]);
            $this->bump($w, $d);
            $this->audit($r, $w, $job, $d->id, 'allocated');

            return $d->id;
        });
    }

    public function edit(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.updateDispatch', 'edit', $i, $id, function ($w, $job, $d) use ($r, $i) {
            $this->guard($d, $i, 'draft');
            $this->checked($w, $job, $d);
            $this->bump($w, $d, ['external_ref' => $i['external_ref'] ?? null, 'transporter_json' => json_encode(['name' => $i['transporter'] ?? null, 'vehicle' => $i['vehicle'] ?? null], JSON_THROW_ON_ERROR)]);
            $this->audit($r, $w, $job, $d->id, 'edited');

            return $d->id;
        });
    }

    public function remove(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.updateDispatch', 'remove', $i, $id, function ($w, $job, $d) use ($r, $i) {
            $this->guard($d, $i, 'draft');
            $row = $this->repo->allocations($w, $d)->where('id', $i['allocation_id'])->first() ?? abort(404);
            $this->q($w, 'dispatch_allocations')->where('id', $row->id)->delete();
            $this->bump($w, $d);
            $this->audit($r, $w, $job, $d->id, 'allocation.removed');

            return $d->id;
        });
    }

    public function cancel(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.updateDispatch', 'cancel', $i, $id, function ($w, $job, $d) use ($r, $i) {
            $this->guard($d, $i, 'draft');
            $this->bump($w, $d, ['status' => 'cancelled']);
            $this->jobBump($w, $job);
            $this->audit($r, $w, $job, $d->id, 'cancelled', $i['reason']);

            return $d->id;
        });
    }

    private function bucket(object $w, object $job, string $bucket): object
    {
        $site = $this->active($w, 'sites', $job->site_id);
        $code = 'SYS-DSP-'.strtoupper($bucket).'-'.$job->vendor_id;
        $v = $this->q($w, 'stock_locations')->where('site_id', $site->id)->where('code', $code)->first();
        if (! $v) {
            $id = DB::table('stock_locations')->insertGetId(['tenant_id' => $w->tenant_id, 'legal_entity_id' => $site->legal_entity_id, 'site_id' => $site->id, 'code' => $code, 'bucket' => $bucket, 'vendor_id' => $job->vendor_id]);
            $v = $this->q($w, 'stock_locations')->where('id', $id)->first();
        }
        abort_unless($v->status === 'active' && $v->bucket === $bucket && $v->warehouse_id === null && $this->same($v->vendor_id, $job->vendor_id) && $this->same($v->legal_entity_id, $site->legal_entity_id), 409, 'Custody location mismatch.');

        return $v;
    }

    private function adjust(object $w, object $loc, $batch, int $delta, int $reservedDelta = 0): void
    {
        $q = $this->q($w, 'stock_balances')->where('location_id', $loc->id)->where('batch_id', $batch);
        $row = $q->lockForUpdate()->first();
        $n = $this->units($row->quantity ?? '0') + $delta;
        $s = $this->units($row->reserved_qty ?? '0') + $reservedDelta;
        abort_unless($n >= 0 && $s >= 0 && $s <= $n && $n <= Q::MAX, 409, 'Stock projection would be invalid.');
        $data = ['quantity' => Q::decimal($n), 'reserved_qty' => Q::decimal($s)];
        if ($row) {
            $q->update($data + ['row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
        } else {
            DB::table('stock_balances')->insert($data + ['tenant_id' => $w->tenant_id, 'location_id' => $loc->id, 'batch_id' => $batch]);
        }
    }

    private function custody(object $w, object $a, object $loc, int $delta): void
    {
        $q = $this->q($w, 'custody_balances')->where('dispatch_allocation_id', $a->id)->where('location_id', $loc->id)->where('batch_id', $a->batch_id);
        $row = $q->lockForUpdate()->first();
        $n = $this->units($row->base_quantity ?? '0') + $delta;
        abort_unless($n >= 0 && $n <= Q::MAX, 409, 'Allocation custody would be invalid.');
        if ($row) {
            $q->update(['base_quantity' => Q::decimal($n), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
        } else {
            DB::table('custody_balances')->insert(['tenant_id' => $w->tenant_id, 'dispatch_allocation_id' => $a->id, 'location_id' => $loc->id, 'batch_id' => $a->batch_id, 'base_quantity' => Q::decimal($n)]);
        }
    }

    private function event(object $w, string $type, string $source, $sourceId, array $data, string $reason): int
    {
        return DB::table('stock_events')->insertGetId(['tenant_id' => $w->tenant_id, 'event_type' => $type, 'source_type' => $source, 'source_id' => $sourceId, 'idempotency_key' => 'dispatch:'.$type.':'.$sourceId, 'payload_hash' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)), 'effective_at' => now(), 'posted_at' => now(), 'posted_by' => $w->membership_id, 'reason' => $reason]);
    }

    private function movement(object $w, int $eid, int $n, object $a, object $from, object $to, int $qty): void
    {
        DB::table('stock_movements')->insert(['tenant_id' => $w->tenant_id, 'event_id' => $eid, 'line_no' => $n, 'batch_id' => $a->batch_id, 'from_location_id' => $from->id, 'to_location_id' => $to->id, 'dispatch_allocation_id' => $a->id, 'base_quantity' => Q::decimal($qty)]);
    }

    private function number(object $w, object $entity): int
    {
        $series = 'JW-DSP';
        $q = $this->q($w, 'document_sequences')->where('legal_entity_id', $entity->id)->where('doc_type', 'dispatch_pilot')->where('series', $series);
        $seq = $q->lockForUpdate()->first();
        if (! $seq) {
            DB::table('document_sequences')->insert(['tenant_id' => $w->tenant_id, 'legal_entity_id' => $entity->id, 'doc_type' => 'dispatch_pilot', 'series' => $series, 'next_number' => 1]);
            $seq = $q->lockForUpdate()->first();
        }
        $serial = (string) $seq->next_number;
        abort_unless(preg_match('/^[1-9][0-9]{0,11}$/D', $serial), 409, 'Pilot document sequence exhausted.');
        $id = DB::table('document_numbers')->insertGetId(['tenant_id' => $w->tenant_id, 'sequence_id' => $seq->id, 'serial_no' => $serial, 'display_no' => $series.'-'.$entity->id.'-'.str_pad($serial, 6, '0', STR_PAD_LEFT), 'allocated_at' => now()]);
        $q->update(['next_number' => DB::raw('next_number+1'), 'updated_at' => now()]);

        return $id;
    }

    public function post(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'dsp-01.postDispatch', 'post', $i, $id, function ($w, $job, $d) use ($r, $i) {
            $this->guard($d, $i, 'draft');
            abort_if($this->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists(), 409, 'Configured approval policies require reviewed dispatch integration.');
            $context = $this->checked($w, $job, $d);
            $rows = $this->repo->allocations($w, $d)->get();
            abort_if($rows->isEmpty(), 422, 'Add a reservation first.');
            // No draft or legacy allocation may duplicate a reservation being consumed.
            $seen = [];
            $totals = [];
            foreach ($rows as $a) {
                abort_if(isset($seen[$a->reservation_id]), 409, 'Duplicate reservation.');
                $seen[$a->reservation_id] = true;
                abort_if($this->repo->usedReservations($w)->where('reservation_id', $a->reservation_id)->where('dispatch_id', '!=', $d->id)->exists(), 409, 'Reservation also linked to a different dispatch.');
                $x = $this->reservation($w, $job, $d, $a->reservation_id);
                abort_unless($this->same($a->revision_line_id, $x['line']->id) && $this->same($a->batch_id, $x['batch']->id) && $this->same($a->uom_id, $x['line']->uom_id) && $this->units($a->quantity) === $x['qty'] && $this->units($a->base_quantity) === $x['qty'], 409, 'Allocation changed.');
                $prev = $this->q($w, 'dispatch_allocations')->where('revision_line_id', $a->revision_line_id)->whereIn('dispatch_id', $this->q($w, 'dispatches')->where('status', 'posted')->select('id'))->sum('base_quantity');
                $totals[$a->revision_line_id] = ($totals[$a->revision_line_id] ?? 0) + $x['qty'];
                abort_unless($this->units($prev) + $totals[$a->revision_line_id] <= $this->units($x['line']->base_quantity), 409, 'Approved line quantity exceeded.');
            }
            $transit = $this->bucket($w, $job, 'transit');
            $eid = $this->event($w, 'dispatch', 'dispatch', $d->id, ['allocations' => $rows->pluck('id')->all()], 'Warehouse issue to transit');
            foreach ($rows as $n => $a) {
                $x = $this->reservation($w, $job, $d, $a->reservation_id);
                $this->adjust($w, $x['loc'], $a->batch_id, -$x['qty'], -$x['qty']);
                $this->adjust($w, $transit, $a->batch_id, $x['qty']);
                $this->custody($w, $a, $transit, $x['qty']);
                $this->movement($w, $eid, $n + 1, $a, $x['loc'], $transit, $x['qty']);
                $this->q($w, 'stock_reservations')->where('id', $a->reservation_id)->update(['status' => 'consumed', 'released_at' => now(), 'updated_at' => now()]);
            }
            $num = $this->number($w, $context['entity']);
            $snapshot = ['issuer' => $context['entity']->legal_name, 'issuer_gstin' => $context['entity']->gstin, 'issuer_address' => json_decode($context['entity']->address_json ?? 'null', true), 'site' => $context['site']->name, 'warehouse' => $context['wh']->name, 'vendor' => $context['vendor']->legal_name, 'vendor_gstin' => $context['vendor']->gstin, 'vendor_address' => json_decode($context['vendor']->address_json ?? 'null', true), 'job_id' => (string) $job->id, 'revision_no' => $context['rev']->revision_no];
            $this->bump($w, $d, ['status' => 'posted', 'posted_at' => now(), 'movement_date' => now()->toDateString(), 'posted_by' => $w->membership_id, 'document_number_id' => $num, 'particulars_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
            $this->jobBump($w, $job);
            $this->audit($r, $w, $job, $d->id, 'posted', $i['reason']);

            return $d->id;
        });
    }

    public function review(Request $r, object $w, string $id, array $i): string
    {
        // Existing discrepancy/acknowledgement read grant is not a posting grant. Require postDispatch + resolveDiscrepancy for this pilot review.
        return $this->write($r, $w, 'dsp-01.postDispatch', 'receipt.review', $i, $id, function ($w, $job, $d) use ($r, $i) {
            abort_unless(JobService::can($this->access->permissions($w->tenant_id, $w->membership_id), 'dsp-04.resolveDiscrepancy'), 403);
            $this->guard($d, $i, 'posted');
            $report = $this->repo->reports($w, $d)->where('id', $i['report_id'])->where('status', 'pending_review')->first() ?? abort(409, 'Report unavailable.');
            $a = $this->repo->allocations($w, $d)->where('id', $report->dispatch_allocation_id)->first() ?? abort(404);
            abort_unless($this->same($a->uom_id, $report->uom_id) && $this->units($a->base_quantity) === $this->units($report->expected_qty), 409, 'Report does not match allocation.');
            $contact = $this->q($w, 'vendor_memberships')->where('id', $report->vendor_membership_id)->where('vendor_id', $job->vendor_id)->first() ?? abort(409);
            abort_if($this->q($w, 'dispatch_acknowledgements')->where('dispatch_allocation_id', $a->id)->exists(), 409, 'Already acknowledged.');
            $snap = json_decode($a->item_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $actual = $this->units($report->reported_qty, (int) $snap['precision']);
            $expected = $this->units($a->base_quantity);
            $diff = abs($actual - $expected);
            $transit = $this->bucket($w, $job, 'transit');
            $transitRow = $this->q($w, 'custody_balances')->where('dispatch_allocation_id', $a->id)->where('batch_id', $a->batch_id)->where('location_id', $transit->id)->first() ?? abort(409);
            abort_unless($this->units($transitRow->base_quantity) === $expected, 409, 'Transit custody changed.');
            // Do not create inventory from an overage: hold all dispatched material in transit and open an exception.
            if ($actual <= $expected) {
                $ack = DB::table('dispatch_acknowledgements')->insertGetId(['tenant_id' => $w->tenant_id, 'dispatch_allocation_id' => $a->id, 'vendor_membership_id' => $contact->id, 'actual_qty' => Q::decimal($actual), 'actual_uom_id' => $a->uom_id, 'confirmed_base_qty' => Q::decimal($actual), 'acknowledged_at' => now(), 'reason' => $report->reason]);
                if ($actual > 0) {
                    $vendor = $this->bucket($w, $job, 'vendor');
                    $eid = $this->event($w, 'dispatch_receipt', 'dispatch_acknowledgement', $ack, ['allocation' => $a->id, 'quantity' => Q::decimal($actual)], 'Reviewed vendor receipt');
                    $this->adjust($w, $transit, $a->batch_id, -$actual);
                    $this->adjust($w, $vendor, $a->batch_id, $actual);
                    $this->custody($w, $a, $transit, -$actual);
                    $this->custody($w, $a, $vendor, $actual);
                    $this->movement($w, $eid, 1, $a, $transit, $vendor, $actual);
                }
            }
            if ($diff > 0) {
                DB::table('discrepancies')->insert(['tenant_id' => $w->tenant_id, 'job_id' => $job->id, 'dispatch_allocation_id' => $a->id, 'batch_id' => $a->batch_id, 'category' => $actual < $expected ? 'dispatch_shortage' : 'dispatch_overage', 'quantity' => Q::decimal($diff), 'uom_id' => $a->uom_id, 'owner_id' => $w->membership_id, 'due_at' => now()->addDays(2), 'reason' => trim(($report->reason ?? '').' | Review: '.$i['reason'])]);
            }
            $this->q($w, 'vendor_receipt_reports')->where('id', $report->id)->update(['status' => $actual === $expected ? 'confirmed' : 'exception', 'updated_at' => now()]);
            $this->bump($w, $d);
            $this->audit($r, $w, $job, $d->id, 'receipt.reviewed', $i['reason']);

            return $d->id;
        });
    }
}
