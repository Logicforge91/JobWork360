<?php

namespace App\Modules\Settlement\Application;

use App\Modules\Billing\Application\BillingService;
use App\Modules\Billing\Application\DecimalMoney as M;
use App\Modules\Billing\Infrastructure\BillingRepository;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Settlement\Infrastructure\SettlementRepository as Repo;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class SettlementService
{
    public const ID = JobService::ID;

    public function __construct(private Repo $repo, private BillingService $billing, private BillingRepository $billRepo, private PaymentProjection $projection, private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    public static function enabled(): bool
    {
        return config('settlement.enabled') && BillingService::enabled();
    }

    public function internal(Request $r, string $permission): object
    {
        abort_unless(self::enabled(), 404);

        return $this->billing->internal($r, $permission);
    }

    public function vendor(Request $r): object
    {
        abort_unless(self::enabled(), 404);

        return $this->billing->vendor($r);
    }

    private function q(object $w, string $t)
    {
        return $this->repo->q($w, $t);
    }

    private function same($a, $b): bool
    {
        return (string) $a === (string) $b;
    }

    private function insert(object $w, string $t, array $data): int
    {
        return DB::table($t)->insertGetId($data + ['tenant_id' => $w->tenant_id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function update($q, array $d): void
    {
        $q->update($d + ['updated_at' => now()]);
    }

    private function bump($q, array $d = []): void
    {
        $this->update($q, $d + ['row_version' => DB::raw('row_version+1')]);
    }

    private function audit(Request $r, object $w, string $type, $id, string $action, string $reason): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'action_code' => 'settlement.'.$action, 'resource_type' => $type, 'resource_id' => $id, 'correlation_id' => (string) Str::uuid(), 'reason' => $reason, 'occurred_at' => now()]);
    }

    private function policy(object $w, string $amount): void
    {
        abort_if($this->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists(), 409, 'Configured approval policies need reviewed settlement integration.');
        try {
            $limit = M::money((string) config('settlement.max_approval_amount'));
        } catch (InvalidArgumentException) {
            abort(409, 'Invalid settlement approval limit.');
        }
        abort_if(M::cmp($amount, $limit) > 0, 409, 'Settlement approval cap exceeded.');
    }

    private function reference(string $ref): string
    {
        $ref = strtoupper(trim($ref));
        abort_unless(preg_match('~^[A-Z0-9][A-Z0-9 ./_-]{0,119}$~D', $ref), 422, 'Invalid external reference.');

        return $ref;
    }

    private function guard(object $record, $version): void
    {
        abort_unless($record->status === 'proposed' && $this->same($record->row_version, $version), 409, 'Proposal state or version changed.');
    }

    private function write(Request $r, object $w, string $entity, string $vendor, array $permissions, string $operation, array $data, \Closure $run): string
    {
        try {
            return DB::transaction(function () use ($r, $w, $entity, $vendor, $permissions, $operation, $data, $run) {
                abort_unless(self::enabled() && DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
                $age = time() - (int) $r->session()->get('mfa_verified_at', 0);
                abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && $age >= 0 && $age <= config('settlement.write_mfa_minutes') * 60, 403, 'Complete MFA again.');
                $fresh = $this->access->resolve($r->user()->id, $w->slug);
                abort_unless($this->same($fresh->membership_id, $w->membership_id), 403);
                $grants = $this->access->permissions($fresh->tenant_id, $fresh->membership_id);
                foreach (array_unique(array_merge(['fin-06.listSettlements'], $permissions)) as $p) {
                    abort_unless(JobService::can($grants, $p), 403);
                }
                $account = $this->repo->account($fresh, $entity, $vendor);
                $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
                $op = 'settlement.'.$operation;
                $hash = hash('sha256', json_encode([$entity, $vendor, $data], JSON_THROW_ON_ERROR));
                $prior = $this->q($fresh, 'idempotency_requests')->where('membership_id', $fresh->membership_id)->where('operation', $op)->where('request_key', $key)->first();
                if ($prior) {
                    abort_unless($prior->status === 'completed' && hash_equals($prior->payload_hash, $hash), 409, 'Request key reused.');

                    return (string) $prior->result_id;
                }
                $id = $run($fresh, $account);
                $this->insert($fresh, 'idempotency_requests', ['membership_id' => $fresh->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'settlement', 'result_id' => $id, 'expires_at' => now()->addDays(7)]);

                return (string) $id;
            }, 3);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }

    private function uniqueRef(object $w, array $a, string $ref, ?object $exclude = null): void
    {
        $q = $this->repo->requests($w, $a)->where('external_ref', $ref);
        if ($exclude) {
            $q->where('id', '!=', $exclude->id);
        }
        abort_if($q->exists() || $this->q($w, 'vendor_payments')->where('vendor_id', $a['party']->id)->where('legal_entity_id', $a['entity']->id)->where('external_ref', $ref)->exists(), 409, 'External reference already exists.');
        // v0.14 pending finance proposals must not silently collide with this module.
        $legacy = $this->q($w, 'managed_billing_payments')->where('reference', $ref)->where('status', 'proposed')->whereIn('invoice_id', $this->repo->invoices($w, $a)->select('id'));
        abort_if($legacy->exists(), 409, 'Resolve existing billing payment proposal first.');
    }

    private function newRequest(object $w, array $a, string $action, array $d): int
    {
        return $this->insert($w, 'managed_settlement_requests', $d + ['vendor_id' => $a['party']->id, 'legal_entity_id' => $a['entity']->id, 'action' => $action, 'created_by' => $w->membership_id]);
    }

    private function lines(object $w, array $a, array $lines, ?object $payment = null, ?string $effective = null): array
    {
        abort_if(count($lines) > config('settlement.max_lines'), 422, 'Too many allocations.');
        $result = [];
        $sum = '0.00';
        foreach ($lines as $l) {
            $id = (string) $l['invoice_id'];
            abort_if(isset($result[$id]), 422, 'Duplicate invoice in request.');
            $invoice = $this->repo->invoice($w, $a, $id);
            abort_if($effective !== null && $effective < $invoice->invoice_date, 422, 'Allocation date precedes invoice date. Record an advance first.');
            $amount = M::money((string) $l['amount']);
            abort_unless(M::cmp($amount, '0') > 0 && M::cmp($amount, $this->billing->balances($w, $invoice)['outstanding']) <= 0, 422, 'Allocation exceeds current invoice outstanding.');
            if ($payment) {
                abort_if($this->q($w, 'payment_allocations')->where('payment_id', $payment->id)->where('invoice_id', $id)->exists(), 409, 'This payment already has an allocation to that invoice.');
            }
            $result[$id] = ['invoice_id' => $id, 'amount' => $amount];
            $sum = M::add($sum, $amount);
        }

        return ['lines' => array_values($result), 'sum' => $sum];
    }

    private function saveLines(object $w, int $request, array $lines): void
    {
        foreach ($lines as $l) {
            $this->insert($w, 'managed_settlement_lines', $l + ['request_id' => $request]);
        }
    }

    private function managedOriginal(object $w, array $a, string $id): array
    {
        $p = $this->repo->payment($w, $a, $id);
        abort_if($p->reversal_of_id !== null, 409, 'Use original payment.');
        $v = $this->projection->original($w, $p);
        abort_unless($v['meta'] && ! $v['reversal'], 409, 'Only active v0.15 originals are actionable.');

        return $v;
    }

    public function proposeRecord(Request $r, object $w, string $entity, string $vendor, array $i): string
    {
        return $this->write($r, $w, $entity, $vendor, ['fin-04.recordExternalPayment'], 'record', $i, function ($w, $a) use ($r, $i) {
            $ref = $this->reference($i['external_ref']);
            $this->uniqueRef($w, $a, $ref);
            $amount = M::money($i['amount']);
            abort_unless(M::cmp($amount, '0') > 0, 422);
            $lines = $this->lines($w, $a, $i['lines'] ?? [], null, $i['effective_on']);
            $kind = $i['kind'];
            abort_unless($kind === 'payment' ? $lines['sum'] === $amount : $lines['sum'] === '0.00', 422, 'Normal payment must allocate the entire amount; an advance is recorded unallocated.');
            $id = $this->newRequest($w, $a, 'record', ['record_kind' => $kind, 'external_ref' => $ref, 'effective_on' => $i['effective_on'], 'amount' => $amount, 'reason' => $i['reason']]);
            $this->saveLines($w, $id, $lines['lines']);
            $this->audit($r, $w, 'settlement_request', $id, 'record.proposed', $i['reason']);

            return $id;
        });
    }

    public function proposeAllocation(Request $r, object $w, string $entity, string $vendor, string $payment, array $i): string
    {
        return $this->write($r, $w, $entity, $vendor, ['fin-04.allocatePayment'], 'allocate.'.$payment, $i, function ($w, $a) use ($r, $payment, $i) {
            $v = $this->managedOriginal($w, $a, $payment);
            abort_unless($v['kind'] === 'advance', 409, 'Only advances have available credit.');
            $ls = $this->lines($w, $a, $i['lines'] ?? [], $v['payment'], $i['effective_on']);
            abort_unless(M::cmp($ls['sum'], '0') > 0 && M::cmp($ls['sum'], $v['available']) <= 0, 422, 'Allocation exceeds available advance.');
            abort_if($i['effective_on'] < $v['payment']->paid_on, 422, 'Effective date precedes payment.');
            $id = $this->newRequest($w, $a, 'allocate', ['target_payment_id' => $payment, 'effective_on' => $i['effective_on'], 'amount' => $ls['sum'], 'reason' => $i['reason']]);
            $this->saveLines($w, $id, $ls['lines']);
            $this->audit($r, $w, 'settlement_request', $id, 'allocate.proposed', $i['reason']);

            return $id;
        });
    }

    private function reversalDate(object $w, object $payment, string $date): void
    {
        $latest = $this->q($w, 'managed_settlement_requests')->where('target_payment_id', $payment->id)->where('action', 'allocate')->where('status', 'approved')->max('effective_on');
        abort_if($date < $payment->paid_on || ($latest !== null && $date < $latest), 422, 'Reversal date precedes original payment or later allocation.');
    }

    public function proposeReverse(Request $r, object $w, string $entity, string $vendor, string $payment, array $i): string
    {
        return $this->write($r, $w, $entity, $vendor, ['fin-04.reversePayment'], 'reverse.'.$payment, $i, function ($w, $a) use ($r, $payment, $i) {
            $v = $this->managedOriginal($w, $a, $payment);
            $ref = $this->reference($i['external_ref']);
            $this->uniqueRef($w, $a, $ref);
            $this->reversalDate($w, $v['payment'], $i['effective_on']);
            // Capture exact allocations for review; changes require a fresh proposal.
            $id = $this->newRequest($w, $a, 'reverse', ['target_payment_id' => $payment, 'external_ref' => $ref, 'effective_on' => $i['effective_on'], 'amount' => $v['payment']->amount, 'reason' => $i['reason']]);
            foreach ($v['allocations'] as $al) {
                $this->insert($w, 'managed_settlement_lines', ['request_id' => $id, 'invoice_id' => $al->invoice_id, 'amount' => $al->amount]);
            }
            $this->audit($r, $w, 'settlement_request', $id, 'reverse.proposed', $i['reason']);

            return $id;
        });
    }

    public function proposeReconcile(Request $r, object $w, string $entity, string $vendor, string $payment, array $i): string
    {
        return $this->write($r, $w, $entity, $vendor, ['fin-06.proposeReconciliation'], 'reconcile.'.$payment, $i, function ($w, $a) use ($r, $payment, $i) {
            $p = $this->repo->payment($w, $a, $payment);
            $meta = $this->q($w, 'managed_settlement_payment_meta')->where('payment_id', $p->id)->first() ?? abort(409, 'Only managed payments may be reconciled.');
            if ($p->reversal_of_id !== null) {
                $o = $this->repo->payment($w, $a, (string) $p->reversal_of_id);
                $v = $this->projection->original($w, $o);
                abort_unless($this->same($v['reversal']?->id, $p->id), 409);
            } else {
                $this->projection->original($w, $p);
            }
            abort_unless($meta->reconciliation_request_id === null && $i['effective_on'] >= $p->paid_on, 409, 'Already reconciled or invalid evidence date.');
            $id = $this->newRequest($w, $a, 'reconcile', ['target_payment_id' => $payment, 'effective_on' => $i['effective_on'], 'amount' => $p->amount, 'reason' => $i['reason']]);
            $this->audit($r, $w, 'settlement_request', $id, 'reconcile.proposed', $i['reason']);

            return $id;
        });
    }

    private function post(object $w, object $req, ?object $original = null): int
    {
        $pid = $this->insert($w, 'vendor_payments', ['vendor_id' => $req->vendor_id, 'legal_entity_id' => $req->legal_entity_id, 'external_ref' => $req->external_ref, 'paid_on' => $req->effective_on, 'currency' => 'INR', 'amount' => $req->amount, 'recorded_by' => $req->created_by, 'status' => 'posted', 'reversal_of_id' => $original?->id, 'reason' => $req->reason]);
        $this->insert($w, 'managed_settlement_payment_meta', ['payment_id' => $pid, 'origin_request_id' => $req->id, 'kind' => $original ? 'reversal' : $req->record_kind]);

        return $pid;
    }

    private function allocate(object $w, object $req, int|string $pid, iterable $lines): void
    {
        foreach ($lines as $l) {
            $aid = $this->insert($w, 'payment_allocations', ['payment_id' => $pid, 'invoice_id' => $l->invoice_id, 'amount' => $l->amount]);
            $this->update($this->repo->lines($w, $req)->where('invoice_id', $l->invoice_id), ['allocation_id' => $aid]);
            $this->bump($this->q($w, 'vendor_invoices')->where('id', $l->invoice_id));
        }
    }

    public function review(Request $r, object $w, string $entity, string $vendor, string $request, array $i): string
    {
        // Permission is selected by the stored action, then checked again inside the lock.
        $a = $this->repo->account($w, $entity, $vendor);
        $pre = $this->repo->request($w, $a, $request);
        $perm = match ($pre->action) {
            'record','allocate' => 'fin-04.allocatePayment','reverse' => 'fin-06.approveReversal','reconcile' => 'fin-06.approveReconciliation',default => abort(409)
        };

        return $this->write($r, $w, $entity, $vendor, [$perm], 'review.'.$request, $i, function ($w, $a) use ($r, $request, $i, $pre) {
            $req = $this->repo->request($w, $a, $request);
            abort_unless($req->action === $pre->action, 409);
            $this->guard($req, $i['version']);
            abort_if($this->same($req->created_by, $w->membership_id), 403, 'Independent checker required.');
            $fields = ['status' => 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason']];
            if ($i['decision'] === 'approve') {
                $this->policy($w, M::money((string) $req->amount));
                $rows = $this->repo->lines($w, $req)->get();
                $raw = $rows->map(fn ($l) => ['invoice_id' => (string) $l->invoice_id, 'amount' => (string) $l->amount])->all();
                switch ($req->action) {
                    case 'record':
                        $this->uniqueRef($w, $a, $req->external_ref, $req);
                        $ls = $this->lines($w, $a, $raw, null, $req->effective_on);
                        $kind = $req->record_kind;
                        abort_unless($kind === 'payment' ? $ls['sum'] === M::money((string) $req->amount) : ($kind === 'advance' && $ls['sum'] === '0.00'), 409, 'Invalid requested amount.');
                        $pid = $this->post($w, $req);
                        $this->allocate($w, $req, $pid, $rows);
                        $fields['result_payment_id'] = $pid;
                        break;
                    case 'allocate':
                        $v = $this->managedOriginal($w, $a, (string) $req->target_payment_id);
                        $ls = $this->lines($w, $a, $raw, $v['payment'], $req->effective_on);
                        abort_unless($v['kind'] === 'advance' && $ls['sum'] === M::money((string) $req->amount) && M::cmp($ls['sum'], '0') > 0 && M::cmp($ls['sum'], $v['available']) <= 0 && $req->effective_on >= $v['payment']->paid_on, 409, 'Advance changed.');
                        $this->allocate($w, $req, $v['payment']->id, $rows);
                        break;
                    case 'reverse':
                        $v = $this->managedOriginal($w, $a, (string) $req->target_payment_id);
                        $p = $v['payment'];
                        $this->uniqueRef($w, $a, $req->external_ref, $req);
                        $this->reversalDate($w, $p, $req->effective_on);
                        abort_unless(M::cmp((string) $req->amount, (string) $p->amount) === 0 && $req->effective_on >= $p->paid_on && $rows->count() === $v['allocations']->count(), 409, 'Payment changed; reject and propose again.');
                        foreach ($v['allocations'] as $al) {
                            $l = $rows->firstWhere('invoice_id', $al->invoice_id);
                            abort_unless($l && M::cmp((string) $l->amount, (string) $al->amount) === 0, 409, 'Allocations changed.');
                            $this->repo->invoice($w, $a, (string) $al->invoice_id);
                        }
                        $pid = $this->post($w, $req, $p);
                        foreach ($v['allocations'] as $al) {
                            $aid = $this->insert($w, 'payment_allocations', ['payment_id' => $pid, 'invoice_id' => $al->invoice_id, 'amount' => $al->amount, 'reversal_of_id' => $al->id]);
                            $this->update($this->repo->lines($w, $req)->where('invoice_id', $al->invoice_id), ['allocation_id' => $aid]);
                            $this->bump($this->q($w, 'vendor_invoices')->where('id', $al->invoice_id));
                        }
                        $fields['result_payment_id'] = $pid;
                        break;
                    case 'reconcile':
                        $p = $this->repo->payment($w, $a, (string) $req->target_payment_id);
                        $meta = $this->q($w, 'managed_settlement_payment_meta')->where('payment_id', $p->id)->first() ?? abort(409);
                        $original = $p->reversal_of_id === null ? $p : $this->repo->payment($w, $a, (string) $p->reversal_of_id);
                        $v = $this->projection->original($w, $original);
                        abort_unless(($p->reversal_of_id === null || $this->same($v['reversal']?->id, $p->id)) && $meta->reconciliation_request_id === null && M::cmp((string) $p->amount, (string) $req->amount) === 0 && $req->effective_on >= $p->paid_on, 409, 'Reconciliation state changed.');
                        $this->update($this->q($w, 'managed_settlement_payment_meta')->where('payment_id', $p->id), ['reconciliation_request_id' => $req->id]);
                        break;
                    default:abort(409);
                }
                $fields['status'] = 'approved';
            }
            $this->bump($this->repo->requests($w, $a)->where('id', $req->id), $fields);
            $this->audit($r, $w, 'settlement_request', $req->id, $req->action.'.'.$i['decision'], $i['reason']);

            return $req->id;
        });
    }

    public function proposeSchedule(Request $r, object $w, string $entity, string $vendor, array $i): string
    {
        return $this->write($r, $w, $entity, $vendor, ['fin-06.manageSchedules'], 'schedule.propose', $i, function ($w, $a) use ($r, $i) {
            $invoice = $this->repo->invoice($w, $a, $i['invoice_id']);
            abort_unless(M::cmp($this->billing->balances($w, $invoice)['outstanding'], '0') > 0 && $i['due_on'] >= $invoice->invoice_date, 422, 'Invoice settled or due date precedes invoice.');
            $q = $this->repo->schedules($w, $a)->where('invoice_id', $invoice->id);
            abort_if((clone $q)->where('status', 'proposed')->exists(), 409, 'Review existing due-date proposal.');
            $id = $this->insert($w, 'managed_payment_schedules', ['invoice_id' => $invoice->id, 'version' => (int) ((clone $q)->max('version')) + 1, 'due_on' => $i['due_on'], 'created_by' => $w->membership_id, 'reason' => $i['reason']]);
            $this->audit($r, $w, 'payment_schedule', $id, 'schedule.proposed', $i['reason']);

            return $id;
        });
    }

    public function reviewSchedule(Request $r, object $w, string $entity, string $vendor, string $schedule, array $i): string
    {
        return $this->write($r, $w, $entity, $vendor, ['fin-06.approveSchedules'], 'schedule.review.'.$schedule, $i, function ($w, $a) use ($r, $schedule, $i) {
            $s = $this->repo->schedule($w, $a, $schedule);
            $this->guard($s, $i['version']);
            abort_if($this->same($s->created_by, $w->membership_id), 403, 'Independent checker required.');
            $invoice = $this->repo->invoice($w, $a, (string) $s->invoice_id);
            $fields = ['status' => 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason']];
            if ($i['decision'] === 'approve') {
                $this->policy($w, '0.00');
                abort_unless(M::cmp($this->billing->balances($w, $invoice)['outstanding'], '0') > 0, 409, 'Invoice settled.');
                $this->bump($this->repo->schedules($w, $a)->where('invoice_id', $invoice->id)->where('status', 'active'), ['status' => 'retired']);
                $fields['status'] = 'active';
            }
            $this->bump($this->repo->schedules($w, $a)->where('id', $schedule), $fields);
            $this->audit($r, $w, 'payment_schedule', $schedule, 'schedule.'.$i['decision'], $i['reason']);

            return $schedule;
        });
    }

    public function report(object $w, array $a, bool $vendor = false): array
    {
        $cap = (int) config('settlement.max_report_records');
        $inv = $this->repo->invoices($w, $a)->orderBy('id')->limit($cap + 1)->get();
        $payments = $this->repo->payments($w, $a)->orderBy('id')->limit($cap + 1)->get();
        abort_if($inv->count() > $cap || $payments->count() > $cap, 409, 'Account exceeds pilot report capacity; reviewed pagination required.');
        $entries = [];
        $invoices = [];
        $cash = [];
        $gross = $credited = $paid = $outstanding = $advance = '0.00';
        $ageing = array_fill_keys(['not_scheduled', 'not_due', '1_30', '31_60', '61_90', 'over_90'], '0.00');
        $today = now()->toDateString();
        foreach ($inv as $i) {
            $invoice = $this->repo->invoice($w, $a, (string) $i->id, $vendor);
            $b = $this->billing->balances($w, $invoice);
            $s = $this->repo->activeSchedule($w, $invoice);
            $bucket = 'not_scheduled';
            if ($s) {
                $days = (int) (new \DateTimeImmutable($s->due_on))->diff(new \DateTimeImmutable($today))->format('%r%a');
                $bucket = match (true) {
                    $days <= 0 => 'not_due',$days <= 30 => '1_30',$days <= 60 => '31_60',$days <= 90 => '61_90',default => 'over_90'
                };
            }
            $ageing[$bucket] = M::add($ageing[$bucket], $b['outstanding']);
            foreach (['gross', 'credited', 'paid', 'outstanding'] as $key) {
                $$key = M::add($$key, $b[$key]);
            }
            $invoices[] = ['invoice' => $invoice, 'balance' => $b, 'schedule' => $s, 'bucket' => $bucket];
            $entries[] = ['date' => $invoice->invoice_date, 'type' => 'invoice', 'ref' => $invoice->invoice_ref, 'increase' => $b['gross'], 'decrease' => '0.00', 'id' => 'I'.$invoice->id];
            foreach ($this->billRepo->credits($w, $invoice)->get() as $c) {
                $entries[] = ['date' => $c->effective_on, 'type' => 'reducing_note', 'ref' => $c->credit_ref, 'increase' => '0.00', 'decrease' => M::add((string) $c->net_amount, (string) $c->tax_amount), 'id' => 'C'.$c->id];
            }
        }
        $cashOut = $cashReversed = '0.00';
        foreach ($payments as $p) {
            $original = $p->reversal_of_id === null ? $p : $this->repo->payment($w, $a, (string) $p->reversal_of_id);
            $v = $this->projection->original($w, $original);
            if ($p->reversal_of_id === null) {
                $cashOut = M::add($cashOut, (string) $p->amount);
                $advance = M::add($advance, $v['available']);
                $cash[] = $v;
                $entries[] = ['date' => $p->paid_on, 'type' => 'payment', 'ref' => $p->external_ref, 'increase' => '0.00', 'decrease' => M::money((string) $p->amount), 'id' => 'P'.$p->id];
            } else {
                abort_unless($this->same($v['reversal']?->id, $p->id), 409);
                $cashReversed = M::add($cashReversed, (string) $p->amount);
                $entries[] = ['date' => $p->paid_on, 'type' => 'payment_reversal', 'ref' => $p->external_ref, 'increase' => M::money((string) $p->amount), 'decrease' => '0.00', 'id' => 'R'.$p->id];
            }
        }
        $netCash = M::sub($cashOut, $cashReversed);
        abort_unless($netCash === M::add($paid, $advance), 409, 'Settlement cash and allocation totals do not reconcile.');
        $netPosition = bcsub($outstanding, $advance, 2);
        usort($entries, fn ($x, $y) => [$x['date'], $x['id']] <=> [$y['date'], $y['id']]);
        $running = '0.00';
        foreach ($entries as &$e) {
            $running = bcsub(bcadd($running, $e['increase'], 2), $e['decrease'], 2);
            $e['running'] = $running;
        }unset($e);
        abort_unless(bccomp($running, $netPosition, 2) === 0, 409, 'Statement and balance totals differ.');
        $summary = compact('gross', 'credited', 'paid', 'outstanding', 'advance', 'netCash', 'netPosition');

        return compact('invoices','cash','entries','ageing','summary');
    }
}
