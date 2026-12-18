<?php

namespace App\Modules\Reconciliation\Application;

use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Receipts\Application\ReceiptService;
use App\Modules\Reconciliation\Infrastructure\ReconciliationRepository as Repo;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ReconciliationService
{
    public const ID = JobService::ID;

    public const ACTIONS = ['shortage_loss', 'shortage_found', 'overage_confirm_expected', 'process_loss', 'vendor_scrap'];

    private const OPEN = ['accepted', 'in_progress', 'partially_received', 'completed'];

    public function __construct(private Repo $repo, private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    public static function enabled(): bool
    {
        return config('reconciliation.enabled') && ReceiptService::enabled();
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

    private function u($value): int
    {
        try {
            return MaterialAccounting::units($value);
        } catch (InvalidArgumentException $e) {
            abort(409, 'Invalid stored quantity: '.$e->getMessage());
        }
    }

    private function add(int $a, int $b): int
    {
        try {
            return MaterialAccounting::add($a, $b);
        } catch (InvalidArgumentException $e) {
            abort(409, $e->getMessage());
        }
    }

    private function sum(iterable $values): int
    {
        $n = 0;
        foreach ($values as $v) {
            $n = $this->add($n, $this->u($v));
        }

        return $n;
    }

    private function signed(int $v): string
    {
        return MaterialAccounting::signed($v);
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function active(object $w, string $t, $id): object
    {
        return $this->q($w, $t)->where('id', $id)->where('status', 'active')->first() ?? abort(404);
    }

    private function open(object $job): void
    {
        abort_unless(in_array($job->status, self::OPEN, true), 409, 'Job is not open for reconciliation.');
    }

    private function policy(object $w): void
    {
        abort_if($this->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists(), 409, 'Configured approval policies require reviewed integration.');
    }

    private function insert(object $w, string $table, array $fields): int
    {
        return DB::table($table)->insertGetId($fields + ['tenant_id' => $w->tenant_id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function audit(Request $r, object $w, object $job, string $type, $id, string $action, string $reason): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $job->site_id, 'action_code' => 'reconciliation.'.$action, 'resource_type' => $type, 'resource_id' => $id, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    // Common lock with inventory, dispatch, and receipts. Scope and authorization precede replay.
    private function write(Request $r, object $w, string|array $p, string $op, string $jobId, array $i, \Closure $command): string
    {
        return DB::transaction(function () use ($r, $w, $p, $op, $jobId, $i, $command) {
            abort_unless(self::enabled() && DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
            abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('reconciliation.write_mfa_minutes') * 60, 403, 'Complete MFA again.');
            $fresh = $this->access->resolve($r->user()->id, $w->slug);
            abort_unless($this->same($fresh->membership_id, $w->membership_id), 403);
            $grants = $this->access->permissions($fresh->tenant_id, $fresh->membership_id);
            foreach (array_merge(['rec-03.getJobReconciliation'], (array) $p) as $permission) {
                abort_unless(JobService::can($grants, $permission), 403);
            }
            $job = $this->repo->job($fresh, $jobId);
            $op = 'reconciliation.'.$op.'.'.$jobId;
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $hash = $this->hash($i);
            $old = $this->q($fresh, 'idempotency_requests')->where('membership_id', $fresh->membership_id)->where('operation', $op)->where('request_key', $key)->first();
            if ($old) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key reused.');

                return (string) $old->result_id;
            }
            $result = $command($fresh, $job);
            $this->insert($fresh, 'idempotency_requests', ['membership_id' => $fresh->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'reconciliation', 'result_id' => $result, 'expires_at' => now()->addDays(7)]);

            return (string) $result;
        }, 3);
    }

    private function guard(object $row, $version, string $status): void
    {
        abort_unless($row->status === $status && $this->same($row->row_version, $version), 409, 'State/version changed; reload.');
    }

    private function bucket(object $w, object $job, string $bucket, bool $create = false): object
    {
        $site = $this->active($w, 'sites', $job->site_id);
        $this->active($w, 'legal_entities', $site->legal_entity_id);
        $this->active($w, 'vendors', $job->vendor_id);
        $code = $bucket === 'virtual_sink' ? 'SYS-VIRTUAL-SINK' : 'SYS-DSP-'.strtoupper($bucket).'-'.$job->vendor_id;
        $q = $this->q($w, 'stock_locations')->where('site_id', $site->id)->where('code', $code);
        $loc = $q->first();
        if (! $loc && $create) {
            $this->insert($w, 'stock_locations', ['legal_entity_id' => $site->legal_entity_id, 'site_id' => $site->id, 'code' => $code, 'bucket' => $bucket, 'vendor_id' => $bucket === 'virtual_sink' ? null : $job->vendor_id]);
            $loc = $q->first();
        }
        abort_unless($loc && $loc->status === 'active' && $loc->bucket === $bucket && $loc->warehouse_id === null && $this->same($loc->legal_entity_id, $site->legal_entity_id) && ($bucket === 'virtual_sink' ? $loc->vendor_id === null : $this->same($loc->vendor_id, $job->vendor_id)), 409, 'Invalid custody or sink location.');

        return $loc;
    }

    private function balance(object $w, object $loc, $batch): int
    {
        return $this->u($this->q($w, 'stock_balances')->where('location_id', $loc->id)->where('batch_id', $batch)->value('quantity') ?? '0');
    }

    private function custodyRow(object $w, object $a, object $loc): ?object
    {
        return $this->q($w, 'custody_balances')->where('dispatch_allocation_id', $a->id)->where('batch_id', $a->batch_id)->where('location_id', $loc->id)->first();
    }

    private function verifyPool(object $w, object $loc, $batch): bool
    {
        $total = $this->sum($this->q($w, 'custody_balances')->where('location_id', $loc->id)->where('batch_id', $batch)->pluck('base_quantity'));

        return $total === $this->balance($w, $loc, $batch);
    }

    private function validLocation(object $w, object $job, object $loc): bool
    {
        $site = $this->q($w, 'sites')->where('id', $job->site_id)->first();

        return $site && $this->same($site->id, $loc->site_id) && $this->same($site->legal_entity_id, $loc->legal_entity_id) && (! in_array($loc->bucket, ['transit', 'vendor'], true) || ($this->same($job->vendor_id, $loc->vendor_id) && $loc->warehouse_id === null));
    }

    // Derive operational reconciliation from immutable ledger, receipt, QC and disposition data; do not mix UOMs.
    public function allocationReport(object $w, object $job, object $a): array
    {
        $issues = [];
        $blocked = [];
        $issued = $this->u($a->base_quantity);
        $moves = $this->q($w, 'stock_movements')->where('dispatch_allocation_id', $a->id)->orderBy('id')->limit(config('reconciliation.max_movements_per_allocation') + 1)->get();
        abort_if($moves->count() > config('reconciliation.max_movements_per_allocation'), 409, 'Movement volume exceeds pilot report limit.');
        $locs = $this->q($w, 'stock_locations')->whereIn('id', $moves->pluck('from_location_id')->merge($moves->pluck('to_location_id'))->unique())->get()->keyBy('id');
        $events = $this->q($w, 'stock_events')->whereIn('id', $moves->pluck('event_id')->unique())->get()->keyBy('id');
        $net = [];
        $ledgerIssue = 0;
        $ledgerReceived = 0;
        $ledgerAccepted = 0;
        $ledgerRejected = 0;
        $ledgerPreTerminal = 0;
        $ledgerQcScrap = 0;
        $ledgerRework = 0;
        $allowed = [
            'dispatch' => ['warehouse_available:transit'],
            'dispatch_receipt' => ['transit:vendor'],
            'material_receipt' => ['vendor:qc_hold'],
            'qc_disposition' => ['qc_hold:warehouse_available', 'qc_hold:qc_reject'],
            'qc_scrap' => ['qc_reject:virtual_sink'],
            'qc_rework_stage' => ['qc_reject:rework_hold'],
            'reconciliation_custody' => ['transit:vendor'],
            'reconciliation_loss' => ['transit:virtual_sink', 'vendor:virtual_sink'],
            'reconciliation_scrap' => ['vendor:virtual_sink'],
        ];
        foreach ($moves as $m) {
            $from = $locs->get($m->from_location_id);
            $to = $locs->get($m->to_location_id);
            $event = $events->get($m->event_id);
            $qty = $this->u($m->base_quantity);
            if (! $from || ! $to || ! $event || $event->reversal_of_id !== null || ! $this->same($m->batch_id, $a->batch_id) || $qty <= 0 || ! $this->validLocation($w, $job, $from) || ! $this->validLocation($w, $job, $to) || ! in_array($from->bucket.':'.$to->bucket, $allowed[$event->event_type] ?? [], true)) {
                $issues[] = 'Unrecognized or out-of-scope stock movement '.$m->id;

                continue;
            }
            foreach ([[$from, -$qty], [$to, $qty]] as [$loc,$delta]) {
                if (in_array($loc->bucket, ['transit', 'vendor', 'qc_hold', 'qc_reject', 'rework_hold'], true)) {
                    $v = ($net[$loc->id] ?? 0) + $delta;
                    abort_if(abs($v) > Q::MAX, 409, 'Allocation ledger aggregate too large.');
                    $net[$loc->id] = $v;
                    if ($v < 0) {
                        $issues[] = 'Negative allocation movement balance at '.$loc->code;
                    }
                }
            }
            if ($event->event_type === 'dispatch') {
                if ($event->source_type !== 'dispatch' || ! $this->same($event->source_id, $a->dispatch_id)) {
                    $issues[] = 'Dispatch issue event source differs from allocation.';
                }
                $ledgerIssue = $this->add($ledgerIssue, $qty);
            }
            if ($event->event_type === 'material_receipt') {
                $ledgerReceived = $this->add($ledgerReceived, $qty);
            }
            if ($event->event_type === 'qc_disposition' && $to->bucket === 'warehouse_available') {
                $ledgerAccepted = $this->add($ledgerAccepted, $qty);
            }
            if ($event->event_type === 'qc_disposition' && $to->bucket === 'qc_reject') {
                $ledgerRejected = $this->add($ledgerRejected, $qty);
            }
            if (in_array($event->event_type, ['reconciliation_loss', 'reconciliation_scrap'], true)) {
                $ledgerPreTerminal = $this->add($ledgerPreTerminal, $qty);
            }
            if ($event->event_type === 'qc_scrap') {
                $ledgerQcScrap = $this->add($ledgerQcScrap, $qty);
            }
            if ($event->event_type === 'qc_rework_stage') {
                $ledgerRework = $this->add($ledgerRework, $qty);
            }
        }
        $buckets = ['transit' => 0, 'vendor' => 0, 'qc_hold' => 0, 'qc_reject' => 0, 'rework_hold' => 0];
        $versions = [];
        $custody = $this->q($w, 'custody_balances')->where('dispatch_allocation_id', $a->id)->orderBy('id')->get();
        foreach ($custody as $c) {
            $loc = $this->q($w, 'stock_locations')->where('id', $c->location_id)->first();
            if (! $loc || ! in_array($loc->bucket, ['transit', 'vendor'], true) || ! $this->validLocation($w, $job, $loc) || ! $this->same($c->batch_id, $a->batch_id)) {
                $issues[] = 'Invalid custody row '.$c->id;

                continue;
            }
            $v = $this->u($c->base_quantity);
            $versions[] = [(string) $c->id, (string) $c->row_version, Q::decimal($v)];
            if ($v !== ($net[$loc->id] ?? 0) || ! $this->verifyPool($w, $loc, $a->batch_id)) {
                $issues[] = 'Custody projection mismatch at '.$loc->code;
            }
            $buckets[$loc->bucket] = $this->add($buckets[$loc->bucket], $v);
        }
        foreach ($net as $locId => $qty) {
            $loc = $locs->get($locId);
            if ($qty < 0) {
                continue;
            }
            if (in_array($loc->bucket, ['transit', 'vendor'], true)) {
                if (! $custody->contains(fn ($c) => $this->same($c->location_id, $locId))) {
                    $issues[] = 'Missing custody row '.$loc->code;
                }
            } else {
                if ($this->balance($w, $loc, $a->batch_id) !== $qty) {
                    $issues[] = 'Hold projection mismatch at '.$loc->code;
                }
                $buckets[$loc->bucket] = $this->add($buckets[$loc->bucket], $qty);
            }
        }
        $received = 0;
        $accepted = 0;
        $rejected = 0;
        $pending = 0;
        $receiptVersions = [];
        foreach ($this->repo->receiptLines($w, $job, $a)->orderBy('id')->get() as $line) {
            $r = $this->q($w, 'material_receipts')->where('id', $line->receipt_id)->first();
            $qty = $this->u($line->base_quantity);
            $received = $this->add($received, $qty);
            $receiptVersions[] = [(string) $line->id, (string) $r->id, (string) $r->row_version];
            if (! $this->same($line->batch_id, $a->batch_id) || ! $this->same($line->uom_id, $a->uom_id) || ! $this->q($w, 'managed_receipt_workflows')->where('receipt_id', $r->id)->exists()) {
                $issues[] = 'Unmanaged or inconsistent receipt line '.$line->id;
            }
            $receiptEvents = $events->filter(fn ($ev) => $ev->event_type === 'material_receipt' && $ev->source_type === 'material_receipt' && $this->same($ev->source_id, $r->id));
            if ($receiptEvents->count() !== 1) {
                $issues[] = 'Missing or duplicate receipt stock event '.$r->id;
            } else {
                $receiptMoves = $moves->filter(fn ($mv) => $this->same($mv->event_id, $receiptEvents->first()->id));
                if ($receiptMoves->count() !== 1 || $this->u($receiptMoves->first()->base_quantity) !== $qty || ($locs->get($receiptMoves->first()->to_location_id)?->code) !== 'SYS-RCV-QC_HOLD-'.$line->id) {
                    $issues[] = 'Receipt movement does not match line '.$line->id;
                }
            }
            $ins = $this->q($w, 'qc_inspections')->where('receipt_line_id', $line->id)->get();
            $ds = $this->q($w, 'qc_dispositions')->where('receipt_line_id', $line->id)->get();
            if ($ds->isEmpty()) {
                $pending = $this->add($pending, $qty);
                $blocked[] = 'Receipt '.$r->id.' awaits QC disposition.';
                if ($ins->count() > 1) {
                    $issues[] = 'Multiple inspections on receipt '.$r->id;
                }

                continue;
            }
            if ($ds->count() !== 1 || $ins->count() !== 1 || $ins->first()->status !== 'posted' || (int) $ds->first()->reversal_flag !== 0 || ! $this->same($ins->first()->id, $ds->first()->inspection_id)) {
                $issues[] = 'Unsupported QC/reversal state on receipt '.$r->id;

                continue;
            }
            $d = $ds->first();
            $good = $this->u($d->accepted_qty);
            $bad = $this->u($d->rejected_qty);
            if ($this->add($good, $bad) !== $qty) {
                $issues[] = 'QC quantity mismatch on receipt '.$r->id;
            }
            $qcEvent = $events->get($d->event_id);
            if (! $qcEvent || $qcEvent->event_type !== 'qc_disposition' || $qcEvent->source_type !== 'qc_inspection' || ! $this->same($qcEvent->source_id, $ins->first()->id)) {
                $issues[] = 'QC event does not match inspection '.$ins->first()->id;
            } else {
                $goodMoves = 0;
                $badMoves = 0;
                foreach ($moves->filter(fn ($mv) => $this->same($mv->event_id, $qcEvent->id)) as $mv) {
                    if ($locs->get($mv->from_location_id)?->code !== 'SYS-RCV-QC_HOLD-'.$line->id) {
                        $issues[] = 'QC move source does not match receipt line '.$line->id;
                    }
                    $target = $locs->get($mv->to_location_id);
                    if ($target?->bucket === 'warehouse_available') {
                        $goodMoves = $this->add($goodMoves, $this->u($mv->base_quantity));
                    } elseif ($target?->bucket === 'qc_reject' && $target->code === 'SYS-RCV-QC_REJECT-'.$line->id) {
                        $badMoves = $this->add($badMoves, $this->u($mv->base_quantity));
                    } else {
                        $issues[] = 'QC move target does not match receipt line '.$line->id;
                    }
                }
                if ($goodMoves !== $good || $badMoves !== $bad) {
                    $issues[] = 'QC movement split differs from posted decision '.$d->id;
                }
            }
            $accepted = $this->add($accepted, $good);
            $rejected = $this->add($rejected, $bad);
            $rej = $this->q($w, 'qc_rejections')->where('disposition_id', $d->id)->get();
            if ($bad > 0) {
                if ($rej->count() !== 1 || $this->u($rej->first()->quantity) !== $bad) {
                    $issues[] = 'QC rejection inconsistent on receipt '.$r->id;
                } elseif ($rej->first()->status !== 'scrapped') {
                    $blocked[] = 'Rejection '.$rej->first()->id.' is not terminally resolved.';
                }
            } elseif ($rej->isNotEmpty()) {
                $issues[] = 'Unexpected rejection on receipt '.$r->id;
            }
        }
        $preTerminal = 0;
        $qcScrap = 0;
        $loss = 0;
        $vendorScrap = 0;
        $dispositionIds = [];
        foreach ($this->q($w, 'material_dispositions')->where('dispatch_allocation_id', $a->id)->orderBy('id')->get() as $d) {
            if ($d->status !== 'posted') {
                if (! in_array($d->status, ['rejected', 'cancelled'], true)) {
                    $blocked[] = 'Pending disposition '.$d->id;
                }

                continue;
            }
            $loc = $this->q($w, 'stock_locations')->where('id', $d->location_id)->first();
            $qty = $this->u($d->base_quantity);
            $event = $events->get($d->event_id);
            if (! $loc || ! $event || ! $this->same($d->batch_id, $a->batch_id)) {
                $issues[] = 'Disposition source mismatch '.$d->id;

                continue;
            }
            $dispositionMoves = $moves->filter(fn ($mv) => $this->same($mv->event_id, $d->event_id));
            if ($dispositionMoves->count() !== 1 || ! $this->same($dispositionMoves->first()->from_location_id, $d->location_id) || $this->u($dispositionMoves->first()->base_quantity) !== $qty || $locs->get($dispositionMoves->first()->to_location_id)?->bucket !== 'virtual_sink') {
                $issues[] = 'Terminal stock event does not match disposition '.$d->id;
            }
            $dispositionIds[] = [(string) $d->id, (string) $d->event_id, $d->type_code, Q::decimal($qty)];
            if (in_array($loc->bucket, ['transit', 'vendor'], true) && in_array($event->event_type, ['reconciliation_loss', 'reconciliation_scrap'], true)) {
                $preTerminal = $this->add($preTerminal, $qty);
                if ($event->event_type === 'reconciliation_loss') {
                    $loss = $this->add($loss, $qty);
                } else {
                    $vendorScrap = $this->add($vendorScrap, $qty);
                }
            } elseif ($loc->bucket === 'qc_reject' && $event->event_type === 'qc_scrap') {
                $qcScrap = $this->add($qcScrap, $qty);
            } else {
                $issues[] = 'Unsupported material disposition '.$d->id;
            }
        }
        try {
            $gaps = MaterialAccounting::gaps($issued, $buckets['transit'], $buckets['vendor'], $received, $preTerminal, $accepted, $rejected, $pending, $buckets['qc_reject'], $buckets['rework_hold'], $qcScrap);
        } catch (InvalidArgumentException $e) {
            abort(409, $e->getMessage());
        }
        if ($issued !== $ledgerIssue || $received !== $ledgerReceived || $accepted !== $ledgerAccepted || $rejected !== $ledgerRejected || $preTerminal !== $ledgerPreTerminal || $qcScrap !== $ledgerQcScrap || $buckets['rework_hold'] !== $ledgerRework || $pending !== $buckets['qc_hold']) {
            $issues[] = 'Ledger and source-document quantities differ.';
        }
        foreach ($gaps as $label => $gap) {
            if ($gap !== 0) {
                $issues[] = 'Nonzero '.$label.': '.$this->signed($gap);
            }
        }
        foreach ($buckets as $label => $amount) {
            if ($amount > 0) {
                $blocked[] = 'Outstanding '.$label.': '.Q::decimal($amount);
            }
        }
        $unit = $this->q($w, 'uoms')->where('id', $a->uom_id)->value('code');
        $snap = json_decode($a->item_snapshot, true, 512, JSON_THROW_ON_ERROR);

        return ['allocation_id' => (string) $a->id, 'line_id' => (string) $a->revision_line_id, 'dispatch_id' => (string) $a->dispatch_id, 'batch_id' => (string) $a->batch_id, 'uom_id' => (string) $a->uom_id, 'unit' => $unit, 'sku' => $snap['sku'] ?? '', 'lot' => $snap['lot'] ?? '', 'issued' => Q::decimal($issued), 'transit' => Q::decimal($buckets['transit']), 'vendor' => Q::decimal($buckets['vendor']), 'received' => Q::decimal($received), 'accepted' => Q::decimal($accepted), 'rejected' => Q::decimal($rejected), 'qc_hold' => Q::decimal($buckets['qc_hold']), 'reject_hold' => Q::decimal($buckets['qc_reject']), 'rework_hold' => Q::decimal($buckets['rework_hold']), 'pre_terminal' => Q::decimal($preTerminal), 'process_loss' => Q::decimal($loss), 'vendor_scrap' => Q::decimal($vendorScrap), 'qc_scrap' => Q::decimal($qcScrap), 'gaps' => array_map(fn ($n) => $this->signed($n), $gaps), 'integrity' => array_values(array_unique($issues)), 'blockers' => array_values(array_unique($blocked)), 'custody_versions' => $versions, 'receipt_versions' => $receiptVersions, 'movement_ids' => $moves->pluck('id')->map(fn ($id) => (string) $id)->all(), 'dispositions' => $dispositionIds];
    }

    public function report(object $w, object $job): array
    {
        $revision = $this->repo->revision($w, $job);
        $blockers = [];
        $allocations = $this->repo->allocations($w, $job)->orderBy('id')->limit(config('reconciliation.max_allocations') + 1)->get();
        abort_if($allocations->count() > config('reconciliation.max_allocations'), 409, 'Job exceeds pilot allocation limit.');
        if (! in_array($job->status, self::OPEN, true)) {
            $blockers[] = 'Job is not open.';
        }
        if ($revision->status !== 'approved' || ! $revision->approved_at) {
            $blockers[] = 'Latest job revision is not approved.';
        }
        if ($allocations->isEmpty()) {
            $blockers[] = 'No posted managed allocations.';
        }
        if ($this->repo->dispatches($w, $job)->whereNotIn('status', ['posted', 'cancelled'])->exists()) {
            $blockers[] = 'Draft or unsettled dispatch exists.';
        }
        if ($this->repo->dispatches($w, $job)->where('status', 'posted')->whereNotIn('id', $this->q($w, 'managed_dispatch_workflows')->select('dispatch_id'))->exists()) {
            $blockers[] = 'Unmanaged posted dispatch exists.';
        }
        if ($this->repo->dispatches($w, $job)->where('status', 'posted')->where('revision_id', '!=', $revision->id)->exists()) {
            $blockers[] = 'Posted dispatch from another revision exists.';
        }
        if ($this->q($w, 'stock_reservations')->where('status', 'active')->whereIn('job_revision_line_id', $this->q($w, 'job_revision_lines')->whereIn('revision_id', $this->q($w, 'job_revisions')->where('job_id', $job->id)->select('id'))->select('id'))->exists()) {
            $blockers[] = 'Active reservations remain.';
        }
        if ($this->repo->receipts($w, $job)->whereNotIn('status', ['posted', 'cancelled'])->exists()) {
            $blockers[] = 'Draft or unsettled receipt exists.';
        }
        if ($this->repo->receipts($w, $job)->where('status', 'posted')->whereNotIn('id', $this->q($w, 'managed_receipt_workflows')->select('receipt_id'))->exists()) {
            $blockers[] = 'Unmanaged posted receipt exists.';
        }
        $postedReceipts = $this->repo->receipts($w, $job)->where('status', 'posted');
        if ((clone $postedReceipts)->whereNotIn('id', $this->q($w, 'receipt_lines')->select('receipt_id'))->exists() || $this->q($w, 'receipt_lines')->whereIn('receipt_id', $postedReceipts->select('id'))->whereNotIn('dispatch_allocation_id', $allocations->pluck('id'))->exists()) {
            $blockers[] = 'Unlinked posted receipt exists.';
        }
        if ($this->q($w, 'return_requests')->where('job_id', $job->id)->whereNotIn('status', ['received', 'cancelled'])->exists()) {
            $blockers[] = 'Outstanding return request exists.';
        }
        if ($this->q($w, 'rework_orders')->whereIn('rejection_id', $this->q($w, 'qc_rejections')->whereIn('disposition_id', $this->q($w, 'qc_dispositions')->whereIn('receipt_line_id', $this->q($w, 'receipt_lines')->whereIn('receipt_id', $this->repo->receipts($w, $job)->select('id'))->select('id'))->select('id'))->select('id'))->whereIn('status', ['proposed', 'approved', 'dispatched', 'in_progress'])->exists()) {
            $blockers[] = 'Pending or staged rework remains.';
        }
        if ($this->q($w, 'conversion_runs')->where('job_id', $job->id)->exists()) {
            $blockers[] = 'Conversion workflow outside pilot scope.';
        }
        if ($this->q($w, 'discrepancies')->where(fn ($q) => $q->where('job_id', $job->id)->orWhereIn('dispatch_allocation_id', $allocations->pluck('id')))->whereNotIn('status', ['resolved', 'closed'])->exists()) {
            $blockers[] = 'Unresolved discrepancy exists.';
        }
        if ($this->repo->actions($w, $job)->where('status', 'proposed')->exists()) {
            $blockers[] = 'Unreviewed reconciliation action exists.';
        }
        if ($this->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists()) {
            $blockers[] = 'Configured approval policies require reviewed integration.';
        }
        $rows = [];
        $totals = [];
        foreach ($allocations as $a) {
            $row = $this->allocationReport($w, $job, $a);
            $rows[] = $row;
            foreach (array_merge($row['integrity'], $row['blockers']) as $message) {
                $blockers[] = 'Allocation '.$a->id.': '.$message;
            }
            $totals[$a->revision_line_id] = $this->add($totals[$a->revision_line_id] ?? 0, $this->u($a->base_quantity));
        }
        $lines = [];
        $known = [];
        foreach ($this->repo->lines($w, $revision) as $line) {
            $known[] = (string) $line->id;
            $planned = $this->u($line->base_quantity);
            $issued = $totals[$line->id] ?? 0;
            if ($planned !== $issued || $planned === 0) {
                $blockers[] = 'Line '.$line->id.' must have its full approved quantity issued.';
            }
            if ($line->conversion_rule_id !== null || $line->output_item_id !== null) {
                $blockers[] = 'Line '.$line->id.' uses an output/conversion rule.';
            }
            foreach ($allocations->where('revision_line_id', $line->id) as $a) {
                if (! $this->same($line->uom_id, $a->uom_id)) {
                    $blockers[] = 'Allocation '.$a->id.' unit differs from line.';
                }
            }
            $lines[] = ['id' => (string) $line->id, 'description' => $line->description_snapshot, 'unit' => $this->q($w, 'uoms')->where('id', $line->uom_id)->value('code'), 'planned' => Q::decimal($planned), 'issued' => Q::decimal($issued), 'gap' => $this->signed($planned - $issued)];
        }
        foreach (array_keys($totals) as $id) {
            if (! in_array((string) $id, $known, true)) {
                $blockers[] = 'Allocation references another revision line.';
            }
        }
        if ($lines === []) {
            $blockers[] = 'No approved job lines.';
        }
        $discrepancies = $this->repo->discrepancies($w, $job)->orderBy('id')->get(['id', 'category', 'quantity', 'status', 'row_version', 'dispatch_allocation_id'])->map(fn ($d) => (array) $d)->all();
        $actions = $this->repo->actions($w, $job)->orderBy('id')->get(['id', 'allocation_id', 'action_code', 'quantity', 'status', 'row_version', 'event_id'])->map(fn ($a) => (array) $a)->all();
        $returns = $this->q($w, 'return_requests')->where('job_id', $job->id)->orderBy('id')->get(['id', 'dispatch_allocation_id', 'quantity', 'status'])->map(fn ($rr) => (array) $rr)->all();
        $receipts = $this->repo->receipts($w, $job)->orderBy('id')->get(['id', 'status', 'row_version', 'document_number_id'])->map(fn ($r) => (array) $r)->all();

        return ['job_id' => (string) $job->id, 'job_version' => (string) $job->row_version, 'job_status' => $job->status, 'revision_id' => (string) $revision->id, 'lines' => $lines, 'allocations' => $rows, 'discrepancies' => $discrepancies, 'actions' => $actions, 'return_requests' => $returns, 'receipts' => $receipts, 'blockers' => array_values(array_unique($blockers))];
    }

    public static function permissions(string $action, string $phase): array
    {
        abort_unless(in_array($action, self::ACTIONS, true) && in_array($phase, ['propose', 'approve', 'reject', 'withdraw'], true), 422);
        $discrepancy = in_array($action, ['shortage_loss', 'shortage_found', 'overage_confirm_expected'], true);
        $terminal = in_array($action, ['shortage_loss', 'process_loss', 'vendor_scrap'], true);
        $p = [];
        if ($discrepancy) {
            $p[] = match ($phase) {
                'propose','withdraw' => 'dsp-04.updateDiscrepancy','approve' => 'dsp-04.resolveDiscrepancy','reject' => 'dsp-04.rejectDiscrepancyResolution'
            };
        }
        if ($terminal) {
            $p[] = match ($phase) {
                'propose','withdraw' => 'rec-02.createMaterialDisposition','approve' => 'rec-02.approveMaterialDisposition','reject' => 'rec-02.rejectMaterialDisposition'
            };
        }

        return $p;
    }

    private function source(object $w, object $job, object $a, string $action, $discrepancyId, $inputQty): array
    {
        $this->open($job);
        $report = $this->allocationReport($w, $job, $a);
        abort_unless($report['integrity'] === [], 409, 'Resolve ledger integrity exceptions before posting.');
        $batch = $this->active($w, 'item_batches', $a->batch_id);
        $item = $this->active($w, 'items', $batch->item_id);
        $this->active($w, 'uoms', $a->uom_id);
        $snapshot = json_decode($a->item_snapshot, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(isset($snapshot['precision']) && $this->same($item->base_uom_id, $a->uom_id) && (int) $item->precision_digits === (int) $snapshot['precision'], 409, 'Base unit or precision changed.');
        try {
            $qty = Q::units((string) $inputQty, (int) $snapshot['precision']);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
        abort_if($qty <= 0, 422, 'Positive quantity required.');
        $discrepancy = null;
        if (in_array($action, ['shortage_loss', 'shortage_found', 'overage_confirm_expected'], true)) {
            abort_if(empty($discrepancyId), 422, 'Select the discrepancy.');
            $discrepancy = $this->repo->discrepancies($w, $job)->where('id', $discrepancyId)->where('dispatch_allocation_id', $a->id)->first() ?? abort(404);
            abort_unless($discrepancy->status === 'open' && $this->same($discrepancy->batch_id, $a->batch_id) && $this->same($discrepancy->uom_id, $a->uom_id), 409, 'Discrepancy is not open or does not match allocation.');
            $isOver = $action === 'overage_confirm_expected';
            abort_unless($discrepancy->category === ($isOver ? 'dispatch_overage' : 'dispatch_shortage'), 422, 'Action does not match category.');
            abort_if($this->repo->discrepancies($w, $job)->where('dispatch_allocation_id', $a->id)->where('status', 'open')->where('id', '!=', $discrepancy->id)->exists(), 409, 'Multiple open discrepancy cases require manual review.');
            $loc = $this->bucket($w, $job, 'transit');
            $expected = $isOver ? $this->u($a->base_quantity) : $this->u($discrepancy->quantity);
            abort_unless($qty === $expected && $this->u($report['transit']) === $expected, 409, 'Resolution must account for the entire held transit quantity.');
            if ($isOver) {
                abort_if($this->u($report['vendor']) !== 0 || $this->u($report['received']) !== 0 || $this->q($w, 'dispatch_acknowledgements')->where('dispatch_allocation_id', $a->id)->exists(), 409, 'Overage resolution requires original unconfirmed transit.');
            }
        } else {
            abort_if(! empty($discrepancyId), 422, 'Ordinary terminal disposition cannot resolve a discrepancy.');
            abort_if($this->q($w, 'discrepancies')->where('dispatch_allocation_id', $a->id)->whereNotIn('status', ['resolved', 'closed'])->exists(), 409, 'Resolve discrepancy first.');
            abort_if($this->q($w, 'return_requests')->where('dispatch_allocation_id', $a->id)->whereNotIn('status', ['received', 'cancelled'])->exists(), 409, 'Cancel or complete outstanding return requests first.');
            $loc = $this->bucket($w, $job, 'vendor');
        }
        $custody = $this->custodyRow($w, $a, $loc);
        abort_unless($custody && $qty <= $this->u($custody->base_quantity) && $this->verifyPool($w, $loc, $a->batch_id), 409, 'Insufficient or inconsistent custody.');
        $state = ['allocation_id' => (string) $a->id, 'source_location_id' => (string) $loc->id, 'custody_id' => (string) $custody->id, 'custody_version' => (string) $custody->row_version, 'custody_quantity' => Q::decimal($this->u($custody->base_quantity)), 'quantity' => Q::decimal($qty), 'action' => $action, 'discrepancy_id' => $discrepancy ? (string) $discrepancy->id : null, 'discrepancy_version' => $discrepancy ? (string) $discrepancy->row_version : null, 'movement_ids' => $report['movement_ids']];

        return compact('loc', 'custody', 'discrepancy', 'qty', 'state');
    }

    public function propose(Request $r, object $w, string $jobId, array $i): string
    {
        $permissions = self::permissions($i['action'], 'propose');

        return $this->write($r, $w, $permissions, 'propose', $jobId, $i, function ($w, $job) use ($r, $i) {
            $this->open($job);
            $a = $this->repo->allocation($w, $job, $i['allocation_id']);
            abort_unless($this->same($job->row_version, $i['job_version']), 409, 'Job version changed.');
            abort_if($this->repo->actions($w, $job)->where('allocation_id', $a->id)->where('status', 'proposed')->exists(), 409, 'An action is already pending for this allocation.');
            abort_if($this->repo->closures($w, $job)->where('status', 'submitted')->exists(), 409, 'Withdraw or reject the closure request first.');
            $x = $this->source($w, $job, $a, $i['action'], $i['discrepancy_id'] ?? null, $i['quantity']);
            $id = $this->insert($w, 'managed_reconciliation_actions', ['job_id' => $job->id, 'allocation_id' => $a->id, 'discrepancy_id' => $x['discrepancy']?->id, 'source_location_id' => $x['loc']->id, 'action_code' => $i['action'], 'quantity' => Q::decimal($x['qty']), 'created_by' => $w->membership_id, 'source_snapshot' => json_encode($x['state'], JSON_THROW_ON_ERROR), 'source_hash' => $this->hash($x['state']), 'reason' => $i['reason']]);
            $this->audit($r, $w, $job, 'reconciliation_action', $id, 'action.proposed', $i['reason']);

            return $id;
        });
    }

    private function adjustStock(object $w, object $loc, $batch, int $delta): void
    {
        $q = $this->q($w, 'stock_balances')->where('location_id', $loc->id)->where('batch_id', $batch);
        $row = $q->lockForUpdate()->first();
        $qty = $this->u($row->quantity ?? '0') + $delta;
        abort_unless($qty >= 0 && $qty <= Q::MAX && $this->u($row->reserved_qty ?? '0') === 0, 409, 'Invalid custody stock projection.');
        if ($row) {
            $q->update(['quantity' => Q::decimal($qty), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
        } else {
            $this->insert($w, 'stock_balances', ['location_id' => $loc->id, 'batch_id' => $batch, 'quantity' => Q::decimal($qty), 'reserved_qty' => '0']);
        }
    }

    private function adjustCustody(object $w, object $a, object $loc, int $delta): void
    {
        $q = $this->q($w, 'custody_balances')->where('dispatch_allocation_id', $a->id)->where('batch_id', $a->batch_id)->where('location_id', $loc->id);
        $row = $q->lockForUpdate()->first();
        $qty = $this->u($row->base_quantity ?? '0') + $delta;
        abort_unless($qty >= 0 && $qty <= Q::MAX, 409, 'Invalid allocation custody projection.');
        if ($row) {
            $q->update(['base_quantity' => Q::decimal($qty), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
        } else {
            $this->insert($w, 'custody_balances', ['dispatch_allocation_id' => $a->id, 'batch_id' => $a->batch_id, 'location_id' => $loc->id, 'base_quantity' => Q::decimal($qty)]);
        }
    }

    public function review(Request $r, object $w, string $jobId, string $actionId, array $i): string
    {
        $job = $this->repo->job($w, $jobId);
        $action = $this->repo->actions($w, $job)->where('id', $actionId)->first() ?? abort(404);
        $permissions = self::permissions($action->action_code, $i['decision']);

        return $this->write($r, $w, $permissions, 'review.'.$actionId, $jobId, $i, function ($w, $job) use ($r, $actionId, $i) {
            $this->open($job);
            $action = $this->repo->actions($w, $job)->where('id', $actionId)->first() ?? abort(404);
            $this->guard($action, $i['version'], 'proposed');
            $maker = $this->same($action->created_by, $w->membership_id);
            abort_unless($i['decision'] === 'withdraw' ? $maker : ! $maker, 403, 'Independent checker or original maker withdrawal required.');
            $fields = ['status' => $i['decision'] === 'withdraw' ? 'withdrawn' : 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason'], 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()];
            if ($i['decision'] === 'approve') {
                $this->policy($w);
                $a = $this->repo->allocation($w, $job, (string) $action->allocation_id);
                $x = $this->source($w, $job, $a, $action->action_code, $action->discrepancy_id, $action->quantity);
                abort_unless(hash_equals($action->source_hash, $this->hash($x['state'])), 409, 'Source changed; reject or withdraw and create a fresh proposal.');
                $terminal = in_array($action->action_code, ['shortage_loss', 'process_loss', 'vendor_scrap'], true);
                $type = $terminal ? ($action->action_code === 'vendor_scrap' ? 'reconciliation_scrap' : 'reconciliation_loss') : 'reconciliation_custody';
                $to = $this->bucket($w, $job, $terminal ? 'virtual_sink' : 'vendor', true);
                $from = $x['loc'];
                $qty = $x['qty'];
                if (! $terminal) {
                    abort_unless($this->verifyPool($w, $to, $a->batch_id), 409, 'Destination custody projection mismatch.');
                }
                $this->adjustStock($w, $from, $a->batch_id, -$qty);
                $this->adjustCustody($w, $a, $from, -$qty);
                if (! $terminal) {
                    $this->adjustStock($w, $to, $a->batch_id, $qty);
                    $this->adjustCustody($w, $a, $to, $qty);
                }
                $event = $this->insert($w, 'stock_events', ['event_type' => $type, 'source_type' => 'reconciliation_action', 'source_id' => $action->id, 'idempotency_key' => 'reconciliation:action:'.$action->id, 'payload_hash' => $action->source_hash, 'effective_at' => now(), 'posted_at' => now(), 'posted_by' => $w->membership_id, 'reason' => $i['reason']]);
                $this->insert($w, 'stock_movements', ['event_id' => $event, 'line_no' => 1, 'batch_id' => $a->batch_id, 'from_location_id' => $from->id, 'to_location_id' => $to->id, 'dispatch_allocation_id' => $a->id, 'base_quantity' => Q::decimal($qty)]);
                $disposition = null;
                if ($terminal) {
                    $disposition = $this->insert($w, 'material_dispositions', ['dispatch_allocation_id' => $a->id, 'batch_id' => $a->batch_id, 'location_id' => $from->id, 'discrepancy_id' => $action->discrepancy_id, 'type_code' => $action->action_code === 'vendor_scrap' ? 'scrap' : 'loss', 'base_quantity' => Q::decimal($qty), 'scrap_owner' => $action->action_code === 'vendor_scrap' ? 'manufacturer' : null, 'reason' => $action->reason.' | Approved: '.$i['reason'], 'status' => 'posted', 'approved_by' => $w->membership_id, 'event_id' => $event]);
                }
                if ($x['discrepancy']) {
                    $this->repo->discrepancies($w, $job)->where('id', $x['discrepancy']->id)->update(['status' => 'resolved', 'resolution' => $action->action_code.' | '.$i['reason'], 'resolved_at' => now(), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
                }
                $fields['status'] = 'approved';
                $fields['event_id'] = $event;
                $fields['disposition_id'] = $disposition;
                $this->repo->jobs($w)->where('id', $job->id)->update(['row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
                // Postcondition: both pooled and allocation-level equations must still match.
                abort_unless($this->allocationReport($w, $job, $a)['integrity'] === [], 409, 'Stock movement failed conservation check.');
            }
            $this->repo->actions($w, $job)->where('id', $action->id)->update($fields);
            $this->audit($r, $w, $job, 'reconciliation_action', $action->id, 'action.'.$i['decision'], $i['reason']);

            return $action->id;
        });
    }

    public function snapshotHash(array $report): string
    {
        return $this->hash($report);
    }

    public function requestClosure(Request $r, object $w, string $jobId, array $i): string
    {
        return $this->write($r, $w, 'rec-03.closeJob', 'closure.request', $jobId, $i, function ($w, $job) use ($r, $i) {
            $this->open($job);
            $this->policy($w);
            abort_unless($this->same($job->row_version, $i['job_version']), 409, 'Job changed.');
            abort_if($this->repo->closures($w, $job)->where('status', 'submitted')->exists(), 409, 'A closure request is already pending.');
            $report = $this->report($w, $job);
            abort_unless($report['blockers'] === [], 409, 'Closure blocked: '.implode(' | ', array_slice($report['blockers'], 0, 5)));
            $hash = $this->hash($report);
            abort_unless(hash_equals($hash, $i['snapshot_hash']), 409, 'Reconciliation changed; reload.');
            $id = $this->insert($w, 'managed_job_closure_requests', ['job_id' => $job->id, 'created_by' => $w->membership_id, 'job_version' => $job->row_version, 'snapshot' => json_encode($report, JSON_THROW_ON_ERROR), 'snapshot_hash' => $hash, 'reason' => $i['reason']]);
            $this->audit($r, $w, $job, 'job_closure_request', $id, 'closure.requested', $i['reason']);

            return $id;
        });
    }

    public function reviewClosure(Request $r, object $w, string $jobId, string $id, array $i): string
    {
        return $this->write($r, $w, 'rec-03.closeJob', 'closure.review.'.$id, $jobId, $i, function ($w, $job) use ($r, $id, $i) {
            $request = $this->repo->closures($w, $job)->where('id', $id)->first() ?? abort(404);
            $this->guard($request, $i['version'], 'submitted');
            $this->open($job);
            $maker = $this->same($request->created_by, $w->membership_id);
            abort_unless($i['decision'] === 'withdraw' ? $maker : ! $maker, 403, 'Independent checker or original maker withdrawal required.');
            $fields = ['status' => $i['decision'] === 'withdraw' ? 'withdrawn' : 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason'], 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()];
            if ($i['decision'] === 'approve') {
                $this->policy($w);
                $report = $this->report($w, $job);
                abort_unless($report['blockers'] === [] && $this->same($request->job_version, $job->row_version) && hash_equals($request->snapshot_hash, $this->hash($report)), 409, 'Closure blocked or snapshot changed; reject/withdraw and refresh.');
                $closure = $this->insert($w, 'job_closures', ['job_id' => $job->id, 'snapshot_at' => now(), 'snapshot_json' => json_encode($report, JSON_THROW_ON_ERROR), 'decision' => 'closed', 'reason' => $request->reason.' | Approved: '.$i['reason'], 'approved_by' => $w->membership_id]);
                $this->repo->jobs($w)->where('id', $job->id)->update(['status' => 'closed', 'closed_at' => now(), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
                $fields['status'] = 'approved';
                $fields['closure_id'] = $closure;
            }
            $this->repo->closures($w, $job)->where('id', $id)->update($fields);
            $this->audit($r,$w,$job,'job_closure_request',$id,'closure.'.$i['decision'],$i['reason']);

            return $id;
        });
    }
}
