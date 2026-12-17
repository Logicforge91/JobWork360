<?php

namespace App\Modules\Receipts\Application;

use App\Modules\Dispatch\Application\DispatchService;
use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Receipts\Infrastructure\ReceiptRepository as Repo;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReceiptService
{
    public const ID = JobService::ID;

    public function __construct(private Repo $repo, private WorkspaceAccess $access, private SessionRegistry $sessions, private VendorWorkspace $vendors) {}

    public static function enabled(): bool
    {
        return config('receipts.enabled') && DispatchService::enabled();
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

    private function same($a, $b): bool
    {
        return (string) $a === (string) $b;
    }

    private function units($qty, int $precision = 6): int
    {
        try {
            return Q::units((string) $qty, $precision);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }

    private function pos($qty, int $precision = 6): int
    {
        $n = $this->units($qty, $precision);
        abort_if($n <= 0, 422, 'Positive quantity required.');

        return $n;
    }

    private function active(object $w, string $t, $id): object
    {
        return $this->q($w, $t)->where('id', $id)->where('status', 'active')->first() ?? abort(404);
    }

    private function policy(object $w): void
    {
        abort_if($this->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists(), 409, 'Configured approval policies require reviewed receipt/QC integration.');
    }

    private function marker(object $w, string $table, array $fields): void
    {
        DB::table($table)->insert($fields + ['tenant_id' => $w->tenant_id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function audit(Request $r, object $w, ?object $job, string $resource, $id, string $op, ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $job?->site_id, 'action_code' => 'receipt.'.$op, 'resource_type' => $resource, 'resource_id' => $id, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    // Scope resolution is performed before replay, inside the same tenant lock as prior stock writers.
    private function write(Request $r, object $w, string $p, string $op, array $i, \Closure $scope, \Closure $fn, bool $vendor = false): string
    {
        return DB::transaction(function () use ($r, $w, $p, $op, $i, $scope, $fn, $vendor) {
            abort_unless(self::enabled() && DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
            abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('receipts.write_mfa_minutes') * 60, 403, 'Sign in and complete MFA again.');
            if ($vendor) {
                $fresh = $this->vendors->resolve($r->user()->id, $w->slug, (string) $w->vendor_id);
                abort_unless($this->same($fresh->vendor_membership_id, $w->vendor_membership_id), 403);
            } else {
                $fresh = $this->access->resolve($r->user()->id, $w->slug);
                abort_unless($this->same($fresh->membership_id, $w->membership_id) && JobService::can($this->access->permissions($fresh->tenant_id, $fresh->membership_id), $p), 403);
            }
            $ctx = $scope($fresh);
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $op = 'receipt.'.$op;
            $hash = hash('sha256', json_encode($i, JSON_THROW_ON_ERROR));
            $old = $this->q($fresh, 'idempotency_requests')->where('membership_id', $fresh->membership_id)->where('operation', $op)->where('request_key', $key)->first();
            if ($old) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key reused.');

                return (string) $old->result_id;
            }
            $id = $fn($fresh, $ctx);
            $this->marker($fresh, 'idempotency_requests', ['membership_id' => $fresh->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'receipt_workflow', 'result_id' => $id, 'expires_at' => now()->addDays(7)]);

            return (string) $id;
        }, 3);
    }

    private function allocationContext(object $w, object $a): array
    {
        $d = $this->q($w, 'dispatches')->where('id', $a->dispatch_id)->where('status', 'posted')->first() ?? abort(404);
        $job = $this->q($w, 'job_orders')->where('id', $d->job_id)->first() ?? abort(404);
        $site = $this->active($w, 'sites', $job->site_id);
        $entity = $this->active($w, 'legal_entities', $site->legal_entity_id);
        $vendor = $this->active($w, 'vendors', $job->vendor_id);
        $batch = $this->active($w, 'item_batches', $a->batch_id);
        $item = $this->active($w, 'items', $batch->item_id);
        $unit = $this->active($w, 'uoms', $a->uom_id);
        $snapshot = json_decode($a->item_snapshot, true, 512, JSON_THROW_ON_ERROR);
        abort_unless($this->same($item->base_uom_id, $unit->id) && isset($snapshot['precision']) && (int) $snapshot['precision'] === (int) $item->precision_digits, 409, 'Material or base precision changed.');

        return compact('a', 'd', 'job', 'site', 'entity', 'vendor', 'batch', 'item', 'unit', 'snapshot');
    }

    private function jobOpen(array $x): void
    {
        abort_unless(in_array($x['job']->status, ['accepted', 'in_progress', 'partially_received'], true), 409, 'Job is not open for return.');
    }

    private function vendorLocation(object $w, array $x): object
    {
        return $this->q($w, 'stock_locations')->where('site_id', $x['site']->id)->where('legal_entity_id', $x['entity']->id)->where('code', 'SYS-DSP-VENDOR-'.$x['vendor']->id)->where('bucket', 'vendor')->where('vendor_id', $x['vendor']->id)->whereNull('warehouse_id')->where('status', 'active')->first() ?? abort(409, 'No confirmed vendor custody.');
    }

    private function custodyQty(object $w, object $a, object $loc): int
    {
        return $this->units($this->q($w, 'custody_balances')->where('dispatch_allocation_id', $a->id)->where('batch_id', $a->batch_id)->where('location_id', $loc->id)->value('base_quantity') ?? '0');
    }

    private function outstanding(object $w, object $a): int
    {
        $n = 0;
        foreach ($this->q($w, 'return_requests')->where('dispatch_allocation_id', $a->id)->whereIn('status', ['submitted', 'partially_received'])->get() as $rr) {
            $rest = $this->units($rr->quantity) - $this->units($this->repo->postedQty($w, $rr->id));
            abort_if($rest < 0 || $n > Q::MAX - $rest, 409, 'Invalid request projection.');
            $n += $rest;
        }

        return $n;
    }

    public function requestReturn(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, '', 'return.create.'.$i['allocation_id'], $i, fn ($w) => $this->allocationContext($w, $this->repo->allocation($w, $i['allocation_id'], true)), function ($w, $x) use ($r, $i) {
            $this->jobOpen($x);
            $loc = $this->vendorLocation($w, $x);
            $qty = $this->pos($i['quantity'], (int) $x['snapshot']['precision']);
            $left = $this->custodyQty($w, $x['a'], $loc) - $this->outstanding($w, $x['a']);
            abort_unless($qty <= $left, 409, 'Requested quantity exceeds uncommitted vendor custody.');
            $id = DB::table('return_requests')->insertGetId(['tenant_id' => $w->tenant_id, 'job_id' => $x['job']->id, 'dispatch_allocation_id' => $x['a']->id, 'vendor_membership_id' => $w->vendor_membership_id, 'quantity' => Q::decimal($qty), 'uom_id' => $x['a']->uom_id, 'external_ref' => $i['external_ref'] ?? null, 'note' => $i['note'], 'status' => 'submitted']);
            $this->marker($w, 'managed_return_requests', ['return_request_id' => $id]);
            $this->audit($r, $w, $x['job'], 'return_request', $id, 'return.requested', $i['note']);

            return $id;
        }, true);
    }

    private function requestContext(object $w, string $id, bool $vendor = false): array
    {
        $rr = $this->repo->request($w, $id, $vendor);
        $x = $this->allocationContext($w, $this->repo->allocation($w, (string) $rr->dispatch_allocation_id, $vendor));
        abort_unless($this->same($rr->job_id, $x['job']->id) && $this->same($rr->uom_id, $x['a']->uom_id), 409, 'Return request inconsistent.');

        return $x + compact('rr');
    }

    private function draftExists(object $w, object $rr): bool
    {
        return $this->q($w, 'receipt_lines')->where('return_request_id', $rr->id)->whereIn('receipt_id', $this->q($w, 'material_receipts')->where('status', 'draft')->select('id'))->exists();
    }

    public function cancelReturn(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, '', 'return.cancel.'.$id, $i, fn ($w) => $this->requestContext($w, $id, true), function ($w, $x) use ($r, $i) {
            $rr = $x['rr'];
            abort_unless($this->same($rr->vendor_membership_id, $w->vendor_membership_id), 403, 'Only requesting contact can cancel.');
            abort_unless(in_array($rr->status, ['submitted', 'partially_received'], true) && ! $this->draftExists($w, $rr), 409, 'Cancel draft receipt first.');
            $this->q($w, 'return_requests')->where('id', $rr->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->audit($r, $w, $x['job'], 'return_request', $rr->id, 'return.cancelled', $i['reason']);

            return $rr->id;
        }, true);
    }

    private function receiptContext(object $w, string $id): array
    {
        $receipt = $this->repo->receipt($w, $id);
        $line = $this->repo->line($w, $receipt);
        $x = $this->requestContext($w, (string) $line->return_request_id);
        abort_if($x['job']->status === 'closed', 409, 'Closed job is immutable.');
        abort_unless($this->same($receipt->job_id, $x['job']->id) && $this->same($line->dispatch_allocation_id, $x['a']->id) && $this->same($line->batch_id, $x['a']->batch_id) && $this->same($line->uom_id, $x['a']->uom_id), 409, 'Receipt linkage inconsistent.');
        $wh = $this->active($w, 'warehouses', $receipt->warehouse_id);
        abort_unless($this->same($wh->site_id, $x['site']->id), 404);

        return $x + compact('receipt', 'line', 'wh');
    }

    private function remaining(object $w, object $rr): int
    {
        return $this->units($rr->quantity) - $this->units($this->repo->postedQty($w, $rr->id));
    }

    private function eligible(object $w, array $x, int $qty): object
    {
        $this->jobOpen($x);
        abort_unless(in_array($x['rr']->status, ['submitted', 'partially_received'], true) && $qty <= $this->remaining($w, $x['rr']), 409, 'Return request quantity exhausted.');
        $loc = $this->vendorLocation($w, $x);
        abort_unless($qty <= $this->custodyQty($w, $x['a'], $loc), 409, 'Insufficient confirmed vendor custody.');

        return $loc;
    }

    public function create(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'rcv-01.createReceipt', 'create.'.$i['request_id'], $i, fn ($w) => $this->requestContext($w, $i['request_id']), function ($w, $x) use ($r, $i) {
            $qty = $this->pos($i['quantity'], (int) $x['snapshot']['precision']);
            $this->eligible($w, $x, $qty);
            abort_if($this->draftExists($w, $x['rr']), 409, 'A draft receipt already exists for this request.');
            $wh = $this->active($w, 'warehouses', $i['warehouse_id']);
            abort_unless($this->same($wh->site_id, $x['site']->id), 404);
            $id = DB::table('material_receipts')->insertGetId(['tenant_id' => $w->tenant_id, 'job_id' => $x['job']->id, 'warehouse_id' => $wh->id, 'external_ref' => $i['external_ref'] ?? null]);
            $this->marker($w, 'managed_receipt_workflows', ['receipt_id' => $id, 'created_by' => $w->membership_id]);
            DB::table('receipt_lines')->insert(['tenant_id' => $w->tenant_id, 'receipt_id' => $id, 'dispatch_allocation_id' => $x['a']->id, 'batch_id' => $x['a']->batch_id, 'return_request_id' => $x['rr']->id, 'uom_id' => $x['a']->uom_id, 'quantity' => Q::decimal($qty), 'base_quantity' => Q::decimal($qty), 'factor_to_base' => '1.00000000', 'condition_code' => $i['condition_code'], 'item_snapshot' => json_encode($x['snapshot'], JSON_THROW_ON_ERROR)]);
            $this->audit($r, $w, $x['job'], 'material_receipt', $id, 'created');

            return $id;
        });
    }

    private function guard(object $receipt, array $i, string $state): void
    {
        abort_unless($receipt->status === $state && $this->same($receipt->row_version, $i['version']), 409, 'Receipt changed; reload.');
    }

    private function bump(object $w, object $r, array $extra = []): void
    {
        $this->q($w, 'material_receipts')->where('id', $r->id)->update($extra + ['row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
    }

    public function edit(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'rcv-01.updateReceipt', 'edit.'.$id, $i, fn ($w) => $this->receiptContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'draft');
            $qty = $this->pos($i['quantity'], (int) $x['snapshot']['precision']);
            $this->eligible($w, $x, $qty);
            $this->q($w, 'receipt_lines')->where('id', $x['line']->id)->update(['quantity' => Q::decimal($qty), 'base_quantity' => Q::decimal($qty), 'condition_code' => $i['condition_code'], 'updated_at' => now()]);
            $this->bump($w, $x['receipt'], ['external_ref' => $i['external_ref'] ?? null]);
            $this->audit($r, $w, $x['job'], 'material_receipt', $x['receipt']->id, 'edited');

            return $x['receipt']->id;
        });
    }

    public function cancel(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'rcv-01.updateReceipt', 'cancel.'.$id, $i, fn ($w) => $this->receiptContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'draft');
            $this->bump($w, $x['receipt'], ['status' => 'cancelled']);
            $this->audit($r, $w, $x['job'], 'material_receipt', $x['receipt']->id, 'cancelled', $i['reason']);

            return $x['receipt']->id;
        });
    }

    private function location(object $w, array $x, string $bucket, bool $create = true): object
    {
        $code = 'SYS-RCV-'.strtoupper($bucket).'-'.$x['line']->id;
        $q = $this->q($w, 'stock_locations')->where('site_id', $x['site']->id)->where('code', $code);
        $l = $q->first();
        if (! $l && $create) {
            $id = DB::table('stock_locations')->insertGetId(['tenant_id' => $w->tenant_id, 'legal_entity_id' => $x['entity']->id, 'site_id' => $x['site']->id, 'warehouse_id' => $x['wh']->id, 'code' => $code, 'bucket' => $bucket]);
            $l = $q->first();
        }
        abort_unless($l && $l->status === 'active' && $l->bucket === $bucket && $this->same($l->warehouse_id, $x['wh']->id) && $this->same($l->legal_entity_id, $x['entity']->id) && $l->vendor_id === null, 409, 'Invalid receipt hold location.');

        return $l;
    }

    private function sink(object $w, array $x): object
    {
        $q = $this->q($w, 'stock_locations')->where('site_id', $x['site']->id)->where('code', 'SYS-VIRTUAL-SINK');
        $l = $q->first();
        if (! $l) {
            DB::table('stock_locations')->insert(['tenant_id' => $w->tenant_id, 'legal_entity_id' => $x['entity']->id, 'site_id' => $x['site']->id, 'code' => 'SYS-VIRTUAL-SINK', 'bucket' => 'virtual_sink']);
            $l = $q->first();
        }
        abort_unless($l && $l->status === 'active' && $l->bucket === 'virtual_sink' && $l->warehouse_id === null && $l->vendor_id === null && $this->same($l->legal_entity_id, $x['entity']->id), 409, 'Invalid virtual sink.');

        return $l;
    }

    private function adjust(object $w, object $loc, $batch, int $delta): void
    {
        $q = $this->q($w, 'stock_balances')->where('location_id', $loc->id)->where('batch_id', $batch);
        $row = $q->lockForUpdate()->first();
        $qty = $this->units($row->quantity ?? '0') + $delta;
        $reserved = $this->units($row->reserved_qty ?? '0');
        abort_unless($qty >= $reserved && $qty <= Q::MAX, 409, 'Invalid stock projection.');
        if ($row) {
            $q->update(['quantity' => Q::decimal($qty), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
        } else {
            DB::table('stock_balances')->insert(['tenant_id' => $w->tenant_id, 'location_id' => $loc->id, 'batch_id' => $batch, 'quantity' => Q::decimal($qty), 'reserved_qty' => '0']);
        }
    }

    private function event(object $w, string $type, string $source, $id, array $data, string $reason): int
    {
        return DB::table('stock_events')->insertGetId(['tenant_id' => $w->tenant_id, 'event_type' => $type, 'source_type' => $source, 'source_id' => $id, 'idempotency_key' => 'receipt:'.$type.':'.$id, 'payload_hash' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)), 'effective_at' => now(), 'posted_at' => now(), 'posted_by' => $w->membership_id, 'reason' => $reason]);
    }

    private function move(object $w, array $x, int $event, int $n, object $from, object $to, int $qty, bool $terminal = false): void
    {
        $this->adjust($w, $from, $x['a']->batch_id, -$qty);
        if (! $terminal) {
            $this->adjust($w, $to, $x['a']->batch_id, $qty);
        }
        DB::table('stock_movements')->insert(['tenant_id' => $w->tenant_id, 'event_id' => $event, 'line_no' => $n, 'batch_id' => $x['a']->batch_id, 'from_location_id' => $from->id, 'to_location_id' => $to->id, 'dispatch_allocation_id' => $x['a']->id, 'base_quantity' => Q::decimal($qty)]);
    }

    private function number(object $w, array $x): int
    {
        $q = $this->q($w, 'document_sequences')->where('legal_entity_id', $x['entity']->id)->where('doc_type', 'receipt_pilot')->where('series', 'JW-GRN');
        $seq = $q->lockForUpdate()->first();
        if (! $seq) {
            DB::table('document_sequences')->insert(['tenant_id' => $w->tenant_id, 'legal_entity_id' => $x['entity']->id, 'doc_type' => 'receipt_pilot', 'series' => 'JW-GRN', 'next_number' => 1]);
            $seq = $q->lockForUpdate()->first();
        }
        $serial = (string) $seq->next_number;
        abort_unless(preg_match('/^[1-9][0-9]{0,11}$/D', $serial), 409, 'GRN sequence exhausted.');
        $id = DB::table('document_numbers')->insertGetId(['tenant_id' => $w->tenant_id, 'sequence_id' => $seq->id, 'serial_no' => $serial, 'display_no' => 'JW-GRN-'.$x['entity']->id.'-'.str_pad($serial, 6, '0', STR_PAD_LEFT), 'allocated_at' => now()]);
        $q->update(['next_number' => DB::raw('next_number+1'), 'updated_at' => now()]);

        return $id;
    }

    public function post(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'rcv-01.postReceipt', 'post.'.$id, $i, fn ($w) => $this->receiptContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'draft');
            $this->policy($w);
            $qty = $this->pos($x['line']->base_quantity, (int) $x['snapshot']['precision']);
            abort_unless($this->units($x['line']->quantity) === $qty, 409);
            $from = $this->eligible($w, $x, $qty);
            $hold = $this->location($w, $x, 'qc_hold');
            $remaining = $this->remaining($w, $x['rr']) - $qty;
            $cq = $this->q($w, 'custody_balances')->where('dispatch_allocation_id', $x['a']->id)->where('batch_id', $x['a']->batch_id)->where('location_id', $from->id);
            $row = $cq->lockForUpdate()->first() ?? abort(409);
            $left = $this->units($row->base_quantity) - $qty;
            abort_if($left < 0, 409);
            $event = $this->event($w, 'material_receipt', 'material_receipt', $x['receipt']->id, ['line' => $x['line']->id, 'quantity' => Q::decimal($qty)], $i['reason']);
            $this->move($w, $x, $event, 1, $from, $hold, $qty);
            $cq->update(['base_quantity' => Q::decimal($left), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
            $number = $this->number($w, $x);
            $snapshot = ['issuer' => $x['entity']->legal_name, 'vendor' => $x['vendor']->legal_name, 'warehouse' => $x['wh']->name, 'site' => $x['site']->name, 'allocation_id' => (string) $x['a']->id, 'dispatch_id' => (string) $x['d']->id, 'job_id' => (string) $x['job']->id];
            $this->q($w, 'managed_receipt_workflows')->where('receipt_id', $x['receipt']->id)->update(['snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            $this->bump($w, $x['receipt'], ['status' => 'posted', 'document_number_id' => $number, 'received_on' => now()->toDateString(), 'posted_at' => now(), 'posted_by' => $w->membership_id]);
            $this->q($w, 'return_requests')->where('id', $x['rr']->id)->update(['status' => $remaining === 0 ? 'received' : 'partially_received', 'updated_at' => now()]);
            $this->audit($r, $w, $x['job'], 'material_receipt', $x['receipt']->id, 'posted', $i['reason']);

            return $x['receipt']->id;
        });
    }

    public function createTemplate(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'qc-01.createQcTemplate', 'template.create', $i, fn ($w) => ['item' => $this->active($w, 'items', $i['item_id']), 'process' => $this->active($w, 'processes', $i['process_id'])], function ($w, $x) use ($r, $i) {
            $version = (int) $this->q($w, 'qc_templates')->where('item_id', $x['item']->id)->where('process_id', $x['process']->id)->max('version') + 1;
            $id = DB::table('qc_templates')->insertGetId(['tenant_id' => $w->tenant_id, 'item_id' => $x['item']->id, 'process_id' => $x['process']->id, 'version' => $version, 'status' => 'draft']);
            $this->marker($w, 'managed_qc_templates', ['template_id' => $id, 'created_by' => $w->membership_id]);
            DB::table('qc_criteria')->insert(['tenant_id' => $w->tenant_id, 'template_id' => $id, 'criterion_code' => 'VISUAL', 'label' => $i['label'], 'method' => 'visual', 'required_flag' => 1]);
            $this->audit($r, $w, null, 'qc_template', $id, 'template.created');

            return $id;
        });
    }

    public function approveTemplate(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'qc-01.approveQcTemplate', 'template.approve.'.$id, $i, fn ($w) => $this->repo->templates($w)->where('id', $id)->first() ?? abort(404), function ($w, $template) use ($r, $i) {
            $this->policy($w);
            abort_unless($template->status === 'draft', 409);
            $maker = $this->q($w, 'managed_qc_templates')->where('template_id', $template->id)->value('created_by');
            abort_if($this->same($maker, $w->membership_id), 403, 'Independent checker required.');
            $this->active($w, 'items', $template->item_id);
            $this->active($w, 'processes', $template->process_id);
            $this->q($w, 'qc_templates')->where('id', $template->id)->update(['status' => 'approved', 'approved_by' => $w->membership_id, 'updated_at' => now()]);
            $this->audit($r, $w, null, 'qc_template', $template->id, 'template.approved', $i['reason']);

            return $template->id;
        });
    }

    public function defect(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'qc-01.createDefectCode', 'defect.create', $i, fn ($w) => null, function ($w) use ($r, $i) {
            $code = strtoupper($i['code']);
            abort_if($this->q($w, 'defect_codes')->where('code', $code)->exists(), 409, 'Defect code exists.');
            $id = DB::table('defect_codes')->insertGetId(['tenant_id' => $w->tenant_id, 'code' => $code, 'description' => $i['description']]);
            $this->audit($r, $w, null, 'defect_code', $id, 'defect.created');

            return $id;
        });
    }

    public function assign(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'rcv-03.assignInspection', 'qc.assign.'.$id, $i, fn ($w) => $this->receiptContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'posted');
            abort_if($this->repo->inspection($w, $x['line']), 409, 'Inspection already exists.');
            $t = $this->repo->templates($w)->where('id', $i['template_id'])->where('item_id', $x['item']->id)->where('process_id', $x['job']->process_id)->where('status', 'approved')->whereNotNull('approved_by')->first() ?? abort(404);
            $inspector = $this->q($w, 'tenant_memberships')->where('id', $i['inspector_id'])->where('status', 'active')->whereNull('revoked_at')->first() ?? abort(404);
            abort_unless($this->q($w, 'membership_sites')->where('membership_id', $inspector->id)->where('site_id', $x['site']->id)->exists() && ! $this->q($w, 'vendor_memberships')->where('membership_id', $inspector->id)->exists() && JobService::can($this->access->permissions($w->tenant_id, $inspector->id), 'qc-01.saveInspectionResults') && JobService::can($this->access->permissions($w->tenant_id, $inspector->id), 'qc-01.submitInspection'), 403, 'Eligible site inspector required.');
            DB::table('qc_inspections')->insert(['tenant_id' => $w->tenant_id, 'receipt_line_id' => $x['line']->id, 'template_id' => $t->id, 'inspector_id' => $inspector->id, 'status' => 'pending', 'sample_qty' => $x['line']->base_quantity, 'assigned_at' => now()]);
            $this->bump($w, $x['receipt']);
            $this->audit($r, $w, $x['job'], 'material_receipt', $x['receipt']->id, 'qc.assigned');

            return $x['receipt']->id;
        });
    }

    private function inspectionContext(object $w, string $id): array
    {
        $x = $this->receiptContext($w, $id);
        $inspection = $this->repo->inspection($w, $x['line']) ?? abort(404);

        return $x + compact('inspection');
    }

    public function inspect(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'qc-01.saveInspectionResults', 'qc.submit.'.$id, $i, fn ($w) => $this->inspectionContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'posted');
            $inspection = $x['inspection'];
            abort_unless($inspection->status === 'pending' && $this->same($inspection->inspector_id, $w->membership_id) && JobService::can($this->access->permissions($w->tenant_id, $w->membership_id), 'qc-01.submitInspection'), 403, 'Assigned inspector with submit permission required.');
            $template = $this->repo->templates($w)->where('id', $inspection->template_id)->where('status', 'approved')->first() ?? abort(409);
            $criterion = $this->q($w, 'qc_criteria')->where('template_id', $template->id)->where('criterion_code', 'VISUAL')->first() ?? abort(409);
            $a = $this->units($i['accepted'], (int) $x['snapshot']['precision']);
            $b = $this->units($i['rejected'], (int) $x['snapshot']['precision']);
            abort_unless($a + $b === $this->units($x['line']->base_quantity), 422, 'Accepted plus rejected must equal the entire receipt line.');
            abort_if($b > 0 && empty($i['defect_code_id']), 422, 'Defect code required for rejected quantity.');
            $defect = $b > 0 ? $this->active($w, 'defect_codes', $i['defect_code_id'] ?? null) : null;
            $this->marker($w, 'managed_qc_results', ['inspection_id' => $inspection->id, 'accepted_qty' => Q::decimal($a), 'rejected_qty' => Q::decimal($b), 'defect_code_id' => $defect?->id, 'note' => $i['note']]);
            DB::table('qc_measurements')->insert(['tenant_id' => $w->tenant_id, 'inspection_id' => $inspection->id, 'criterion_id' => $criterion->id, 'sample_no' => 1, 'measured_text' => $i['note'], 'passed' => $b === 0 ? 1 : 0, 'observed_at' => now()]);
            $this->q($w, 'qc_inspections')->where('id', $inspection->id)->update(['status' => 'submitted', 'inspected_at' => now(), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
            $this->bump($w, $x['receipt']);
            $this->audit($r, $w, $x['job'], 'material_receipt', $x['receipt']->id, 'qc.submitted', $i['note']);

            return $x['receipt']->id;
        });
    }

    public function approveQc(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'qc-02.postQcDisposition', 'qc.post.'.$id, $i, fn ($w) => $this->inspectionContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'posted');
            $this->policy($w);
            $inspection = $x['inspection'];
            abort_unless($inspection->status === 'submitted' && ! $this->repo->disposition($w, $x['line']), 409, 'Inspection already posted or not submitted.');
            abort_if($this->same($inspection->inspector_id, $w->membership_id), 403, 'Independent QC checker required.');
            $result = $this->repo->result($w, $inspection) ?? abort(409);
            $a = $this->units($result->accepted_qty);
            $b = $this->units($result->rejected_qty);
            abort_unless($a + $b === $this->units($x['line']->base_quantity), 409);
            $hold = $this->location($w, $x, 'qc_hold', false);
            $available = null;
            $reject = null;
            if ($a > 0) {
                abort_if(empty($i['destination_id']), 422, 'Accepted stock location required.');
                $available = $this->active($w, 'stock_locations', $i['destination_id'] ?? null);
                abort_unless($available->bucket === 'warehouse_available' && $available->vendor_id === null && $this->same($available->warehouse_id, $x['wh']->id) && $this->same($available->site_id, $x['site']->id) && $this->same($available->legal_entity_id, $x['entity']->id), 404);
            }
            if ($b > 0) {
                $this->active($w, 'defect_codes', $result->defect_code_id);
                $reject = $this->location($w, $x, 'qc_reject');
            }
            $event = $this->event($w, 'qc_disposition', 'qc_inspection', $inspection->id, ['accepted' => Q::decimal($a), 'rejected' => Q::decimal($b)], $i['reason']);
            $n = 0;
            if ($a > 0) {
                $this->move($w, $x, $event, ++$n, $hold, $available, $a);
            }if ($b > 0) {
                $this->move($w, $x, $event, ++$n, $hold, $reject, $b);
            }
            $did = DB::table('qc_dispositions')->insertGetId(['tenant_id' => $w->tenant_id, 'inspection_id' => $inspection->id, 'receipt_line_id' => $x['line']->id, 'event_id' => $event, 'accepted_qty' => Q::decimal($a), 'rejected_qty' => Q::decimal($b), 'reason' => $i['reason'], 'approved_by' => $w->membership_id]);
            if ($b > 0) {
                DB::table('qc_rejections')->insert(['tenant_id' => $w->tenant_id, 'disposition_id' => $did, 'defect_code_id' => $result->defect_code_id, 'quantity' => Q::decimal($b), 'responsibility' => 'undetermined', 'reason' => $result->note]);
            }
            $this->q($w, 'qc_inspections')->where('id', $inspection->id)->update(['status' => 'posted', 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
            $this->bump($w, $x['receipt']);
            $this->audit($r, $w, $x['job'], 'material_receipt', $x['receipt']->id, 'qc.posted', $i['reason']);

            return $x['receipt']->id;
        });
    }

    private function rejectionContext(object $w, string $id): array
    {
        $x = $this->inspectionContext($w, $id);
        $disposition = $this->repo->disposition($w, $x['line']) ?? abort(404);
        $rejection = $this->repo->rejection($w, $disposition) ?? abort(404);

        return $x + compact('disposition', 'rejection');
    }

    public function proposeAction(Request $r, object $w, string $id, array $i): string
    {
        $p = $i['action'] === 'scrap' ? 'rec-02.createMaterialDisposition' : 'qc-03.createRework';

        return $this->write($r, $w, $p, 'rejection.propose.'.$id, $i, fn ($w) => $this->rejectionContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'posted');
            abort_unless($x['rejection']->status === 'open' && ! $this->repo->actions($w, $x['rejection'])->whereIn('status', ['proposed', 'approved', 'posted'])->exists(), 409, 'Rejection already has an active action.');
            $action = DB::table('rework_orders')->insertGetId(['tenant_id' => $w->tenant_id, 'rejection_id' => $x['rejection']->id, 'action_code' => $i['action'], 'quantity' => $x['rejection']->quantity, 'status' => 'proposed']);
            $this->marker($w, 'managed_qc_actions', ['rework_id' => $action, 'created_by' => $w->membership_id, 'snapshot' => json_encode(['reason' => $i['reason']], JSON_THROW_ON_ERROR)]);
            $this->bump($w, $x['receipt']);
            $this->audit($r, $w, $x['job'], 'material_receipt', $x['receipt']->id, 'rejection.proposed', $i['reason']);

            return $x['receipt']->id;
        });
    }

    public function reviewAction(Request $r, object $w, string $id, array $i): string
    {
        $p = $i['action'] === 'scrap' ? ($i['decision'] === 'approve' ? 'rec-02.approveMaterialDisposition' : 'rec-02.rejectMaterialDisposition') : ($i['decision'] === 'approve' ? 'qc-03.approveRework' : 'qc-03.rejectRework');

        return $this->write($r, $w, $p, 'rejection.review.'.$id, $i, fn ($w) => $this->rejectionContext($w, $id), function ($w, $x) use ($r, $i) {
            $this->guard($x['receipt'], $i, 'posted');
            $this->policy($w);
            $action = $this->repo->actions($w, $x['rejection'])->where('id', $i['action_id'])->where('action_code', $i['action'])->where('status', 'proposed')->first() ?? abort(404);
            $maker = $this->q($w, 'managed_qc_actions')->where('rework_id', $action->id)->value('created_by');
            abort_if($this->same($maker, $w->membership_id), 403, 'Independent checker required.');
            abort_unless($x['rejection']->status === 'open', 409);
            if ($i['decision'] === 'reject') {
                $this->q($w, 'rework_orders')->where('id', $action->id)->update(['status' => 'rejected', 'approved_by' => $w->membership_id, 'updated_at' => now()]);
            } else {
                $qty = $this->pos($action->quantity);
                abort_unless($qty === $this->units($x['rejection']->quantity), 409);
                $from = $this->location($w, $x, 'qc_reject', false);
                $scrap = $action->action_code === 'scrap';
                $to = $scrap ? $this->sink($w, $x) : $this->location($w, $x, 'rework_hold');
                $event = $this->event($w, $scrap ? 'qc_scrap' : 'qc_rework_stage', 'rework_order', $action->id, ['quantity' => Q::decimal($qty)], $i['reason']);
                $this->move($w, $x, $event, 1, $from, $to, $qty, $scrap);
                if ($scrap) {
                    DB::table('material_dispositions')->insert(['tenant_id' => $w->tenant_id, 'dispatch_allocation_id' => $x['a']->id, 'batch_id' => $x['a']->batch_id, 'location_id' => $from->id, 'type_code' => 'scrap', 'base_quantity' => Q::decimal($qty), 'scrap_owner' => 'manufacturer', 'reason' => $i['reason'], 'status' => 'posted', 'approved_by' => $w->membership_id, 'event_id' => $event]);
                }
                $this->q($w, 'rework_orders')->where('id', $action->id)->update(['status' => $scrap ? 'posted' : 'approved', 'event_id' => $event, 'approved_by' => $w->membership_id, 'updated_at' => now()]);
                $this->q($w, 'qc_rejections')->where('id', $x['rejection']->id)->update(['status' => $scrap ? 'scrapped' : 'rework_staged', 'updated_at' => now()]);
            }
            $this->bump($w, $x['receipt']);
            $this->audit($r,$w,$x['job'],'material_receipt',$x['receipt']->id,'rejection.reviewed',$i['reason']);

            return $x['receipt']->id;
        });
    }
}
