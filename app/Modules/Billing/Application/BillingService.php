<?php

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Infrastructure\BillingRepository as Repo;
use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Notifications\Application\NotificationOutbox;
use App\Modules\Reconciliation\Application\ReconciliationService;
use App\Modules\Settlement\Application\PaymentProjection;
use App\Modules\Settlement\Application\SettlementService;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Application\Services\VendorWorkspace;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class BillingService
{
    public const ID = JobService::ID;

    public function __construct(private Repo $repo, private WorkspaceAccess $access, private VendorWorkspace $vendors, private SessionRegistry $sessions) {}

    public static function enabled(): bool
    {
        return config('billing.enabled') && ReconciliationService::enabled();
    }

    public function internal(Request $r, string $p): object
    {
        abort_unless(self::enabled(), 404);
        $grants = $r->attributes->get('manufacturerGrants');
        abort_unless($p === 'owner' ? $grants->contains(TeamCatalogue::OWNER) : JobService::can($grants, $p), 403);

        return $r->attributes->get('manufacturerWorkspace');
    }

    public function vendor(Request $r): object
    {
        abort_unless(self::enabled(), 404);
        $w = $r->attributes->get('vendorWorkspace');
        abort_unless($this->repo->hasVendorGrant($w), 403, 'Billing entitlement required.');

        return $w;
    }

    private function q(object $w, string $t)
    {
        return $this->repo->q($w, $t);
    }

    private function same($a, $b): bool
    {
        return (string) $a === (string) $b;
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function insert(object $w, string $table, array $fields): int
    {
        return DB::table($table)->insertGetId($fields + ['tenant_id' => $w->tenant_id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function update($query, array $fields): void
    {
        $query->update($fields + ['updated_at' => now()]);
    }

    private function bump($query, array $fields): void
    {
        $this->update($query, $fields + ['row_version' => DB::raw('row_version+1')]);
    }

    private function audit(Request $r, object $w, $site, string $type, $id, string $op, string $reason): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $site, 'action_code' => 'billing.'.$op, 'resource_type' => $type, 'resource_id' => $id, 'correlation_id' => (string) Str::uuid(), 'reason' => $reason, 'occurred_at' => now()]);
    }

    private function policy(object $w, string $amount = '0.00'): void
    {
        abort_if($this->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists(), 409, 'Configured approval policies require reviewed finance integration.');
        try {
            $limit = DecimalMoney::money((string) config('billing.max_approval_amount'));
        } catch (InvalidArgumentException) {
            abort(409, 'Invalid finance approval limit.');
        }
        abort_if(DecimalMoney::cmp($amount, $limit) > 0, 409, 'Approval limit exceeded.');
    }

    private function guard(object $row, $version, array $statuses): void
    {
        abort_unless(in_array($row->status, $statuses, true) && $this->same($row->row_version, $version), 409, 'State or version changed; reload.');
    }

    private function reference(string $ref): string
    {
        $ref = strtoupper(trim($ref));
        abort_unless(preg_match('~^[A-Z0-9][A-Z0-9 ./_-]{0,119}$~D', $ref), 422, 'Invalid reference.');

        return $ref;
    }

    private function write(Request $r, object $w, bool $vendor, array $permissions, string $operation, array $i, \Closure $scope, \Closure $command): string
    {
        try {
            return DB::transaction(function () use ($r, $w, $vendor, $permissions, $operation, $i, $scope, $command) {
                abort_unless(self::enabled() && DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
                abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('billing.write_mfa_minutes') * 60, 403, 'Complete MFA again.');
                if ($vendor) {
                    $fresh = $this->vendors->resolve($r->user()->id, $w->slug, (string) $w->vendor_id);
                    abort_unless($this->same($fresh->vendor_membership_id, $w->vendor_membership_id) && $this->repo->hasVendorGrant($fresh), 403);
                } else {
                    $fresh = $this->access->resolve($r->user()->id, $w->slug);
                    $grants = $this->access->permissions($fresh->tenant_id, $fresh->membership_id);
                    foreach ($permissions as $p) {
                        abort_unless($p === 'owner' ? $grants->contains(TeamCatalogue::OWNER) : JobService::can($grants, $p), 403);
                    }
                }
                abort_unless($this->same($fresh->membership_id, $w->membership_id), 403);
                $ctx = $scope($fresh);
                $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
                $op = 'billing.'.$operation;
                $hash = $this->hash($i);
                $old = $this->q($fresh, 'idempotency_requests')->where('membership_id', $fresh->membership_id)->where('operation', $op)->where('request_key', $key)->first();
                if ($old) {
                    abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key reused.');

                    return (string) $old->result_id;
                }
                $result = $command($fresh, $ctx);
                $this->insert($fresh, 'idempotency_requests', ['membership_id' => $fresh->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'billing', 'result_id' => $result, 'expires_at' => now()->addDays(7)]);

                return (string) $result;
            }, 3);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }

    private function jobScope(object $w, string $id, bool $vendor = false): object
    {
        return $this->repo->job($w, $id, $vendor);
    }

    private function invoiceScope(object $w, string $id, bool $vendor = false): array
    {
        $invoice = $this->repo->invoice($w, $id, $vendor);
        $marker = $this->repo->marker($w, $invoice);
        $job = $this->jobScope($w, (string) $marker->job_id, $vendor);
        $site = $this->q($w, 'sites')->where('id', $job->site_id)->first() ?? abort(409, 'Missing site.');
        abort_unless($this->same($job->vendor_id, $invoice->vendor_id) && $this->same($site->legal_entity_id, $invoice->legal_entity_id) && $this->same($job->site_id, $marker->site_id) && $invoice->currency === 'INR', 409, 'Invoice scope mismatch.');

        return compact('invoice', 'marker', 'job', 'site');
    }

    private function owned(object $w, array $ctx): void
    {
        abort_unless($this->same($ctx['marker']->created_by, $w->membership_id), 403, 'Only the draft maker may change or submit it.');
    }

    private function independent(object $w, array $ctx): void
    {
        foreach (['created_by', 'submitted_by', 'matched_by'] as $key) {
            abort_if($this->same($ctx['marker']->$key, $w->membership_id), 403, 'Independent reviewer required.');
        }
    }

    // Trusted closed-job evidence; no fall-back to live rate master or an inferred processed volume.
    public function closedLines(object $w, object $job): array
    {
        $rev = $this->repo->revision($w, $job);
        abort_unless($rev->status === 'approved' && $rev->approved_at, 409, 'Approved revision required.');
        $markers = $this->q($w, 'managed_job_closure_requests')->where('job_id', $job->id)->where('status', 'approved')->whereNotNull('closure_id')->limit(2)->get();
        abort_unless($markers->count() === 1, 409, 'One approved closure required.');
        $marker = $markers->first();
        $closure = $this->q($w, 'job_closures')->where('id', $marker->closure_id)->where('job_id', $job->id)->where('decision', 'closed')->first() ?? abort(409, 'Missing approved closure.');
        $snapshot = json_decode($closure->snapshot_json, true, 512, JSON_THROW_ON_ERROR);
        $request = json_decode($marker->snapshot, true, 512, JSON_THROW_ON_ERROR);
        abort_unless($snapshot == $request && ($snapshot['blockers'] ?? null) === [] && $this->same($snapshot['job_id'] ?? null, $job->id) && $this->same($snapshot['revision_id'] ?? null, $rev->id), 409, 'Closure snapshot inconsistent.');
        $out = [];
        foreach ($this->repo->lines($w, $rev) as $line) {
            $rate = json_decode($line->rate_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $basis = $line->billing_basis;
            abort_unless(in_array($basis, ['accepted', 'processed', 'dispatched'], true) && $line->rate_id && $line->currency === 'INR' && $this->same($line->uom_id, $line->billing_uom_id) && $line->conversion_rule_id === null && $line->output_item_id === null && $this->same($rate['rate_id'] ?? null, $line->rate_id) && ($rate['billing_basis'] ?? null) === $basis && ($rate['currency'] ?? null) === 'INR' && isset($rate['unit_rate']) && DecimalMoney::rate((string) $rate['unit_rate']) === DecimalMoney::rate((string) $line->unit_rate), 409, 'Frozen commercial basis/rate not supported.');
            $issued = $accepted = $received = '0.000000';
            foreach ($snapshot['allocations'] as $a) {
                if ($this->same($a['line_id'], $line->id)) {
                    abort_unless($this->same($a['uom_id'], $line->uom_id) && $a['integrity'] === [] && $a['blockers'] === [], 409, 'Invalid closed allocation.');
                    foreach (['issued', 'accepted', 'received'] as $key) {
                        Q::units((string) $a[$key]);
                        $$key = bcadd($$key, $a[$key], 6);
                        Q::units($$key);
                    }
                }
            }
            abort_unless(bccomp($issued, (string) $line->base_quantity, 6) === 0 && bccomp($accepted, $received, 6) <= 0 && bccomp($received, $issued, 6) <= 0, 409, 'Closure quantity mismatch.');
            $max = match ($basis) {
                'accepted' => $accepted,'processed' => $received,'dispatched' => $issued
            };
            $out[(string) $line->id] = ['line_id' => (string) $line->id, 'closure_id' => (string) $closure->id, 'basis' => $basis, 'unit_rate' => DecimalMoney::rate((string) $line->unit_rate), 'currency' => 'INR', 'uom_id' => (string) $line->billing_uom_id, 'max_qty' => $max, 'issued' => $issued, 'received' => $received, 'accepted' => $accepted, 'description' => $line->description_snapshot];
        }

        return $out;
    }

    private function precision(object $w, string $lineId): int
    {
        $line = $this->q($w, 'job_revision_lines')->where('id', $lineId)->first() ?? abort(409);
        $stable = $this->q($w, 'job_lines')->where('id', $line->job_line_id)->first() ?? abort(409);
        $item = $this->q($w, 'items')->where('id', $stable->item_id)->first() ?? abort(409);
        abort_unless($this->same($item->base_uom_id, $line->uom_id), 409, 'Item base UOM changed.');

        return (int) $item->precision_digits;
    }

    private function generate(object $w, object $job, array $line, string $qty): int
    {
        $amount = DecimalMoney::line($qty, $line['unit_rate']);
        abort_if($this->q($w, 'billing_eligibilities')->where('job_revision_line_id', $line['line_id'])->where('source_type', 'job_closure')->where('source_id', $line['closure_id'])->where('billing_basis', $line['basis'])->exists(), 409, 'Existing eligibility requires reconciliation.');

        return $this->insert($w, 'billing_eligibilities', ['job_revision_line_id' => $line['line_id'], 'source_type' => 'job_closure', 'source_id' => $line['closure_id'], 'billing_basis' => $line['basis'], 'billing_uom_id' => $line['uom_id'], 'quantity' => $qty, 'unit_rate' => $line['unit_rate'], 'currency' => 'INR', 'eligible_amount' => $amount]);
    }

    public function proposeSource(Request $r, object $w, string $jobId, array $i): string
    {
        return $this->write($r, $w, false, ['fin-02.listBillingEligibilities', 'fin-02.matchInvoice'], 'source.propose.'.$jobId, $i, fn ($w) => $this->jobScope($w, $jobId), function ($w, $job) use ($r, $i) {
            $line = $this->closedLines($w, $job)[(string) $i['line_id']] ?? abort(404);
            abort_if($this->repo->sources($w, $job)->where('line_id', $line['line_id'])->whereIn('status', ['generated', 'proposed'])->exists(), 409, 'Source already exists.');
            $processed = $line['basis'] === 'processed';
            if ($processed) {
                abort_if(empty($i['quantity']), 422, 'Verified processed quantity required.');
                Q::units($i['quantity'], $this->precision($w, $line['line_id']));
                $qty = bcadd($i['quantity'], '0', 6);
            } else {
                $qty = $line['max_qty'];
            }
            abort_unless(bccomp($qty, '0', 6) > 0 && bccomp($qty, $line['max_qty'], 6) <= 0, 422, 'Quantity exceeds closed evidence or is zero.');
            $id = $this->insert($w, 'managed_billing_sources', ['job_id' => $job->id, 'closure_id' => $line['closure_id'], 'line_id' => $line['line_id'], 'basis' => $line['basis'], 'quantity' => $qty, 'status' => $processed ? 'proposed' : 'generated', 'eligibility_id' => $processed ? null : $this->generate($w, $job, $line, $qty), 'created_by' => $w->membership_id, 'source_snapshot' => json_encode($line, JSON_THROW_ON_ERROR), 'source_hash' => $this->hash($line), 'reason' => $i['reason']]);
            $this->audit($r, $w, $job->site_id, 'billing_source', $id, 'source.created', $i['reason']);

            return $id;
        });
    }

    public function reviewSource(Request $r, object $w, string $jobId, string $id, array $i): string
    {
        return $this->write($r, $w, false, ['fin-02.listBillingEligibilities', 'fin-03.approveInvoice'], 'source.review.'.$id, $i, fn ($w) => $this->jobScope($w, $jobId), function ($w, $job) use ($r, $id, $i) {
            $s = $this->repo->sources($w, $job)->where('id', $id)->first() ?? abort(404);
            $this->guard($s, $i['version'], ['proposed']);
            abort_if($this->same($s->created_by, $w->membership_id), 403, 'Independent reviewer required.');
            $fields = ['reviewed_by' => $w->membership_id, 'review_reason' => $i['reason'], 'status' => 'rejected'];
            if ($i['decision'] === 'approve') {
                $line = $this->closedLines($w, $job)[(string) $s->line_id] ?? abort(409);
                abort_unless($line['basis'] === 'processed' && hash_equals($s->source_hash, $this->hash($line)), 409, 'Source changed.');
                Q::units((string) $s->quantity, $this->precision($w, $line['line_id']));
                $this->policy($w, DecimalMoney::line((string) $s->quantity, $line['unit_rate']));
                $fields['status'] = 'generated';
                $fields['eligibility_id'] = $this->generate($w, $job, $line, (string) $s->quantity);
            }
            $this->bump($this->repo->sources($w, $job)->where('id', $id), $fields);
            $this->audit($r, $w, $job->site_id, 'billing_source', $id, 'source.'.$i['decision'], $i['reason']);

            return $id;
        });
    }

    public function proposeTax(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, false, ['fin-05.manageTaxRules'], 'tax.propose', $i, fn ($w) => $this->q($w, 'sites')->whereIn('id', $this->repo->sites($w))->where('id', $i['site_id'])->first() ?? abort(404), function ($w, $site) use ($r, $i) {
            $q = $this->repo->rules($w)->where('site_id', $site->id);
            abort_if((clone $q)->where('status', 'proposed')->exists(), 409, 'Review existing proposal first.');
            $version = (int) ((clone $q)->max('version')) + 1;
            $id = $this->insert($w, 'managed_billing_tax_rules', ['site_id' => $site->id, 'version' => $version, 'label' => $i['label'], 'percent' => DecimalMoney::percent($i['percent']), 'created_by' => $w->membership_id, 'reason' => $i['reason']]);
            $this->audit($r, $w, $site->id, 'billing_tax_rule', $id, 'tax.proposed', $i['reason']);

            return $id;
        });
    }

    public function reviewTax(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, false, ['fin-05.approveTaxRules'], 'tax.review.'.$id, $i, fn ($w) => $this->repo->rules($w)->where('id', $id)->first() ?? abort(404), function ($w, $rule) use ($r, $id, $i) {
            $this->guard($rule, $i['version'], ['proposed']);
            abort_if($this->same($rule->created_by, $w->membership_id), 403);
            $fields = ['status' => 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason']];
            if ($i['decision'] === 'approve') {
                $this->policy($w);
                $this->bump($this->repo->rules($w)->where('site_id', $rule->site_id)->where('status', 'active'), ['status' => 'retired']);
                $fields['status'] = 'active';
                $fields['approved_at'] = now();
            }
            $this->bump($this->repo->rules($w)->where('id', $id), $fields);
            $this->audit($r, $w, $rule->site_id, 'billing_tax_rule', $id, 'tax.'.$i['decision'], $i['reason']);

            return $id;
        });
    }

    public function grantVendor(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, false, ['owner'], 'vendor.grant', $i, fn ($w) => $this->q($w, 'vendor_memberships')->where('id', $i['vendor_membership_id'])->first() ?? abort(404), function ($w, $member) use ($r, $i) {
            if ($i['status'] === 'active') {
                abort_unless($member->status === 'active', 409, 'Inactive vendor membership.');
            }
            $q = $this->q($w, 'managed_vendor_billing_grants')->where('vendor_membership_id', $member->id);
            $row = $q->first();
            $fields = ['status' => $i['status'], 'changed_by' => $w->membership_id];
            if ($row) {
                $this->update($q, $fields);
                $id = $row->id;
            } else {
                $id = $this->insert($w, 'managed_vendor_billing_grants', $fields + ['vendor_membership_id' => $member->id]);
            }
            $this->audit($r, $w, null, 'vendor_billing_grant', $id, 'vendor.grant', $i['reason']);

            return $id;
        });
    }

    private function taxSnapshot(object $rule): array
    {
        return ['rule_id' => (string) $rule->id, 'label' => $rule->label, 'version' => $rule->version, 'percent' => DecimalMoney::percent((string) $rule->percent), 'rounding' => 'line_half_up_2'];
    }

    public function createInvoice(Request $r, object $w, bool $vendor, array $i): string
    {
        return $this->write($r, $w, $vendor, ['fin-01.listInvoices', 'fin-01.getInvoice', 'fin-01.createInvoice'], 'invoice.create', $i, fn ($w) => $this->jobScope($w, $i['job_id'], $vendor), function ($w, $job) use ($r, $i) {
            abort_unless($this->repo->eligibilities($w, $job)->exists(), 409, 'No generated eligibility.');
            $site = $this->q($w, 'sites')->where('id', $job->site_id)->where('status', 'active')->first() ?? abort(409);
            $entity = $this->q($w, 'legal_entities')->where('id', $site->legal_entity_id)->where('status', 'active')->first() ?? abort(409);
            $party = $this->q($w, 'vendors')->where('id', $job->vendor_id)->where('status', 'active')->first() ?? abort(409);
            $ref = $this->reference($i['invoice_ref']);
            abort_if($this->q($w, 'vendor_invoices')->where('vendor_id', $job->vendor_id)->where('legal_entity_id', $entity->id)->where('normalized_ref', $ref)->exists(), 409, 'Invoice reference already used.');
            $rule = $this->repo->activeRule($w, $job);
            $snapshot = $this->taxSnapshot($rule);
            $id = $this->insert($w, 'vendor_invoices', ['vendor_id' => $job->vendor_id, 'legal_entity_id' => $entity->id, 'invoice_ref' => trim($i['invoice_ref']), 'normalized_ref' => $ref, 'invoice_date' => $i['invoice_date'], 'currency' => 'INR', 'net_amount' => '0.00', 'tax_amount' => '0.00', 'gross_amount' => '0.00']);
            $this->insert($w, 'managed_vendor_invoices', ['invoice_id' => $id, 'job_id' => $job->id, 'site_id' => $site->id, 'tax_rule_id' => $rule->id, 'created_by' => $w->membership_id, 'tax_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'party_snapshot' => json_encode(['vendor' => $party->legal_name, 'entity' => $entity->legal_name, 'vendor_registration' => $party->gstin, 'entity_registration' => $entity->gstin, 'site' => $site->name], JSON_THROW_ON_ERROR)]);
            $this->audit($r, $w, $site->id, 'vendor_invoice', $id, 'invoice.created', $ref);

            return $id;
        });
    }

    private function totals(object $w, object $invoice): array
    {
        $lines = $this->repo->invoiceLines($w, $invoice)->get();
        $net = DecimalMoney::sum($lines->pluck('net_amount'));
        $tax = DecimalMoney::sum($lines->pluck('tax_amount'));

        return ['net_amount' => $net, 'tax_amount' => $tax, 'gross_amount' => DecimalMoney::add($net, $tax)];
    }

    private function remaining(object $w, object $e, ?object $exclude = null): array
    {
        $q = $this->q($w, 'invoice_matches')->where('eligibility_id', $e->id)->whereIn('status', ['matched', 'approved']);
        if ($exclude) {
            $q->whereNotIn('invoice_line_id', $this->repo->invoiceLines($w, $exclude)->reorder()->select('id'));
        }$matches = $q->get();
        $qty = '0.000000';
        foreach ($matches as $m) {
            $qty = bcadd($qty, (string) $m->claimed_qty, 6);
            Q::units($qty);
        }
        abort_if(bccomp($qty, (string) $e->quantity, 6) > 0, 409, 'Negative eligibility projection.');

        return ['quantity' => bcsub((string) $e->quantity, $qty, 6), 'amount' => DecimalMoney::sub((string) $e->eligible_amount, DecimalMoney::sum($matches->pluck('expected_amount')))];
    }

    public function eligibleRows(object $w, object $job): array
    {
        $rows = [];
        foreach ($this->repo->eligibilities($w, $job)->orderBy('id')->get() as $e) {
            $rows[] = ['eligibility' => $e, 'remaining' => $this->remaining($w, $e)];
        }

return $rows;
    }

    public function addLine(Request $r, object $w, bool $vendor, string $id, array $i): string
    {
        return $this->write($r, $w, $vendor, ['fin-01.getInvoice', 'fin-01.updateInvoice'], 'invoice.line.add.'.$id, $i, fn ($w) => $this->invoiceScope($w, $id, $vendor), function ($w, $ctx) use ($r, $i, $id) {
            $invoice = $ctx['invoice'];
            $this->owned($w, $ctx);
            $this->guard($invoice, $i['version'], ['draft']);
            $e = $this->repo->eligibilities($w, $ctx['job'])->where('id', $i['eligibility_id'])->first() ?? abort(404);
            abort_if($this->repo->invoiceLines($w, $invoice)->count() >= config('billing.max_lines') || $this->q($w, 'managed_invoice_lines')->where('invoice_id', $id)->where('eligibility_id', $e->id)->exists(), 409, 'Duplicate source or maximum lines.');
            Q::units($i['quantity'], $this->precision($w, (string) $e->job_revision_line_id));
            $qty = bcadd($i['quantity'], '0', 6);
            $available = $this->remaining($w, $e, $invoice);
            abort_unless(bccomp($qty, '0', 6) > 0 && bccomp($qty, $available['quantity'], 6) <= 0, 422, 'Quantity exceeds remaining eligibility.');
            $rate = DecimalMoney::rate($i['unit_rate']);
            $net = DecimalMoney::line($qty, $rate);
            $snapshot = json_decode($ctx['marker']->tax_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $tax = DecimalMoney::tax($net, $snapshot['percent']);
            $line = $this->insert($w, 'invoice_lines', ['invoice_id' => $id, 'job_revision_line_id' => $e->job_revision_line_id, 'billing_uom_id' => $e->billing_uom_id, 'quantity' => $qty, 'unit_rate' => $rate, 'net_amount' => $net, 'tax_amount' => $tax, 'tax_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
            $this->insert($w, 'managed_invoice_lines', ['invoice_id' => $id, 'invoice_line_id' => $line, 'eligibility_id' => $e->id]);
            $this->bump($this->q($w, 'vendor_invoices')->where('id', $id), $this->totals($w, $invoice));
            $this->audit($r, $w, $ctx['job']->site_id, 'vendor_invoice', $id, 'line.added', 'Eligibility '.$e->id);

            return $id;
        });
    }

    public function removeLine(Request $r, object $w, bool $vendor, string $id, array $i): string
    {
        return $this->write($r, $w, $vendor, ['fin-01.getInvoice', 'fin-01.updateInvoice'], 'invoice.line.remove.'.$id, $i, fn ($w) => $this->invoiceScope($w, $id, $vendor), function ($w, $ctx) use ($r, $i, $id) {
            $invoice = $ctx['invoice'];
            $this->owned($w, $ctx);
            $this->guard($invoice, $i['version'], ['draft']);
            $line = $this->repo->invoiceLines($w, $invoice)->where('id', $i['line_id'])->first() ?? abort(404);
            $this->q($w, 'managed_invoice_lines')->where('invoice_id', $id)->where('invoice_line_id', $line->id)->delete();
            $this->q($w, 'invoice_lines')->where('id', $line->id)->where('invoice_id', $id)->delete();
            $this->bump($this->q($w, 'vendor_invoices')->where('id', $id), $this->totals($w, $invoice));
            $this->audit($r, $w, $ctx['job']->site_id, 'vendor_invoice', $id, 'line.removed', 'Draft line '.$line->id);

            return $id;
        });
    }

    private function checkedLines(object $w, array $ctx): array
    {
        $invoice = $ctx['invoice'];
        $out = [];
        $tax = json_decode($ctx['marker']->tax_snapshot, true, 512, JSON_THROW_ON_ERROR);
        foreach ($this->repo->invoiceLines($w, $invoice)->get() as $l) {
            $link = $this->q($w, 'managed_invoice_lines')->where('invoice_id', $invoice->id)->where('invoice_line_id', $l->id)->first() ?? abort(409);
            $e = $this->repo->eligibilities($w, $ctx['job'])->where('id', $link->eligibility_id)->first() ?? abort(409);
            $qty = (string) $l->quantity;
            Q::units($qty, $this->precision($w, (string) $l->job_revision_line_id));
            $expected = DecimalMoney::line($qty, (string) $e->unit_rate);
            $net = DecimalMoney::line($qty, (string) $l->unit_rate);
            $taxAmount = DecimalMoney::tax($net, $tax['percent']);
            $remaining = $this->remaining($w, $e, $invoice);
            abort_unless($e->reversal_of_id === null && $e->currency === 'INR' && $this->same($e->job_revision_line_id, $l->job_revision_line_id) && $this->same($e->billing_uom_id, $l->billing_uom_id) && bccomp($qty, '0', 6) > 0 && bccomp($qty, $remaining['quantity'], 6) <= 0 && DecimalMoney::cmp($expected, $remaining['amount']) <= 0, 409, 'Eligibility exhausted or inconsistent.');
            abort_unless(json_decode($l->tax_snapshot, true, 512, JSON_THROW_ON_ERROR) === $tax && DecimalMoney::cmp($net, (string) $l->net_amount) === 0 && DecimalMoney::cmp($taxAmount, (string) $l->tax_amount) === 0, 409, 'Line totals inconsistent.');
            $variance = DecimalMoney::rate((string) $l->unit_rate) !== DecimalMoney::rate((string) $e->unit_rate);
            $out[] = ['line' => (string) $l->id, 'eligibility' => (string) $e->id, 'qty' => $qty, 'expected' => $expected, 'net' => $net, 'tax' => $taxAmount, 'rate' => (string) $l->unit_rate, 'variance' => $variance];
        }
        abort_if(! $out, 422, 'Add at least one invoice line.');
        foreach ($this->totals($w, $invoice) as $key => $v) {
            abort_unless(DecimalMoney::cmp($v, (string) $invoice->$key) === 0, 409, 'Invoice totals inconsistent.');
        }

        return $out;
    }

    public function submit(Request $r, object $w, bool $vendor, string $id, array $i): string
    {
        return $this->write($r, $w, $vendor, ['fin-01.getInvoice', 'fin-01.submitInvoice'], 'invoice.submit.'.$id, $i, fn ($w) => $this->invoiceScope($w, $id, $vendor), function ($w, $ctx) use ($r, $id, $i) {
            $this->owned($w, $ctx);
            $this->guard($ctx['invoice'], $i['version'], ['draft']);
            abort_unless($this->same($ctx['marker']->tax_rule_id, $this->repo->activeRule($w, $ctx['job'])->id), 409, 'Tax rule changed; cancel and create a new reference.');
            $this->checkedLines($w, $ctx);
            $this->update($this->q($w, 'managed_vendor_invoices')->where('invoice_id', $id), ['submitted_by' => $w->membership_id]);
            $this->bump($this->q($w, 'vendor_invoices')->where('id', $id), ['status' => 'submitted', 'submitted_at' => now()]);
            $this->audit($r, $w, $ctx['job']->site_id, 'vendor_invoice', $id, 'invoice.submitted', $i['reason']);

            return $id;
        });
    }

    public function matchInvoice(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, false, ['fin-01.getInvoice', 'fin-02.matchInvoice'], 'invoice.match.'.$id, $i, fn ($w) => $this->invoiceScope($w, $id), function ($w, $ctx) use ($r, $id, $i) {
            $this->guard($ctx['invoice'], $i['version'], ['submitted']);
            $rows = $this->checkedLines($w, $ctx);
            $variance = in_array(true, array_column($rows, 'variance'), true);
            abort_if($this->repo->matches($w, $ctx['invoice'])->exists(), 409, 'Existing match records.');
            foreach ($rows as $a) {
                $this->insert($w, 'invoice_matches', ['invoice_line_id' => $a['line'], 'eligibility_id' => $a['eligibility'], 'claimed_qty' => $a['qty'], 'expected_amount' => $a['expected'], 'claimed_amount' => $a['net'], 'variance_reason' => $a['variance'] ? 'Claimed rate differs from frozen rate' : null, 'status' => $variance ? 'variance' : 'matched']);
                if ($a['variance'] && DecimalMoney::cmp($a['net'], $a['expected']) !== 0) {
                    $this->insert($w, 'invoice_disputes', ['invoice_line_id' => $a['line'], 'owner_id' => $w->membership_id, 'amount' => DecimalMoney::absDiff($a['net'], $a['expected']), 'reason' => 'Claimed rate differs from frozen rate', 'status' => 'open']);
                }
            }
            $this->update($this->q($w, 'managed_vendor_invoices')->where('invoice_id', $id), ['matched_by' => $w->membership_id, 'match_hash' => $this->hash($rows)]);
            $this->bump($this->q($w, 'vendor_invoices')->where('id', $id), ['status' => $variance ? 'disputed' : 'matched']);
            $this->audit($r, $w, $ctx['job']->site_id, 'vendor_invoice', $id, 'invoice.matched', $i['reason']);

            return $id;
        });
    }

    private function terminateInvoice(object $w, array $ctx, string $status): void
    {
        $this->update($this->repo->matches($w, $ctx['invoice']), ['status' => $status]);
        $this->update($this->q($w, 'invoice_disputes')->whereIn('invoice_line_id', $this->repo->invoiceLines($w, $ctx['invoice'])->reorder()->select('id'))->where('status', 'open'), ['status' => 'resolved', 'resolved_at' => now()]);
        $this->bump($this->q($w, 'vendor_invoices')->where('id', $ctx['invoice']->id), ['status' => $status]);
    }

    public function cancel(Request $r, object $w, bool $vendor, string $id, array $i): string
    {
        return $this->write($r, $w, $vendor, ['fin-01.getInvoice', 'fin-01.updateInvoice'], 'invoice.cancel.'.$id, $i, fn ($w) => $this->invoiceScope($w, $id, $vendor), function ($w, $ctx) use ($r, $id, $i) {
            $this->owned($w, $ctx);
            $this->guard($ctx['invoice'], $i['version'], ['draft', 'submitted', 'matched', 'disputed']);
            $this->terminateInvoice($w, $ctx, 'cancelled');
            $this->audit($r, $w, $ctx['job']->site_id, 'vendor_invoice', $id, 'invoice.cancelled', $i['reason']);

            return $id;
        });
    }

    public function reviewInvoice(Request $r, object $w, string $id, array $i): string
    {
        $approve = $i['decision'] === 'approve';

        return $this->write($r, $w, false, ['fin-01.getInvoice', $approve ? 'fin-03.approveInvoice' : 'fin-03.rejectInvoice'], 'invoice.review.'.$id, $i, fn ($w) => $this->invoiceScope($w, $id), function ($w, $ctx) use ($r, $id, $i, $approve) {
            $invoice = $ctx['invoice'];
            $this->independent($w, $ctx);
            $this->guard($invoice, $i['version'], $approve ? ['matched'] : ['submitted', 'matched', 'disputed']);
            if ($approve) {
                $this->policy($w, (string) $invoice->gross_amount);
                $rows = $this->checkedLines($w, $ctx);
                abort_unless(hash_equals((string) $ctx['marker']->match_hash, $this->hash($rows)) && ! in_array(true, array_column($rows, 'variance'), true) && $this->repo->matches($w, $invoice)->count() === count($rows), 409, 'Match snapshot changed.');
                foreach ($rows as $a) {
                    $m = $this->repo->matches($w, $invoice)->where('invoice_line_id', $a['line'])->where('eligibility_id', $a['eligibility'])->where('status', 'matched')->first() ?? abort(409);
                    abort_unless(bccomp((string) $m->claimed_qty, $a['qty'], 6) === 0 && DecimalMoney::cmp((string) $m->expected_amount, $a['expected']) === 0 && DecimalMoney::cmp((string) $m->claimed_amount, $a['net']) === 0, 409);
                    $this->insert($w, 'invoice_approvals', ['match_id' => $m->id, 'approved_by' => $w->membership_id, 'approved_qty' => $a['qty'], 'net_amount' => $a['net'], 'tax_amount' => $a['tax'], 'approved_at' => now()]);
                    $this->update($this->q($w, 'invoice_matches')->where('id', $m->id), ['status' => 'approved']);
                }
                $this->bump($this->q($w, 'vendor_invoices')->where('id', $id), ['status' => 'approved']);
            } else {
                $this->terminateInvoice($w, $ctx, 'rejected');
            }
            $this->update($this->q($w, 'managed_vendor_invoices')->where('invoice_id', $id), ['reviewed_by' => $w->membership_id, 'review_reason' => $i['reason']]);
            $this->audit($r, $w, $ctx['job']->site_id, 'vendor_invoice', $id, 'invoice.'.$i['decision'], $i['reason']);
            if ($approve) {
                NotificationOutbox::record($w, 'invoice_approved', 'vendor_invoice', $id, 'approved');
            }

return $id;
        });
    }

    public function balances(object $w, object $invoice): array
    {
        $gross = DecimalMoney::money((string) $invoice->gross_amount);
        $credited = $paid = $outstanding = '0.00';
        if ($invoice->status === 'approved') {
            $approvals = $this->repo->approvals($w, $invoice)->get();
            $approved = '0.00';
            foreach ($approvals as $a) {
                abort_if($a->reversal_of_id !== null, 409, 'Reversal not supported.');
                $approved = DecimalMoney::add($approved, DecimalMoney::add((string) $a->net_amount, (string) $a->tax_amount));
            }
            abort_unless($approved === $gross, 409, 'Approval balance inconsistent.');
            foreach ($this->repo->credits($w, $invoice)->get() as $c) {
                abort_if($c->reversal_of_id !== null, 409);
                $credited = DecimalMoney::add($credited, DecimalMoney::add((string) $c->net_amount, (string) $c->tax_amount));
            }
            $paid = app(PaymentProjection::class)->invoicePaid($w, $invoice);
            $outstanding = DecimalMoney::sub(DecimalMoney::sub($gross, $credited), $paid);
        }

        return compact('gross', 'credited', 'paid', 'outstanding');
    }

    private function noteCheck(object $w, object $invoice, object $approval, string $net, string $tax): string
    {
        abort_unless($invoice->status === 'approved', 409);
        $amount = DecimalMoney::add($net, $tax);
        $credits = $this->repo->credits($w, $invoice)->where('approval_id', $approval->id)->get();
        abort_unless(DecimalMoney::cmp($amount, '0.00') > 0 && DecimalMoney::cmp($net, DecimalMoney::sub((string) $approval->net_amount, DecimalMoney::sum($credits->pluck('net_amount')))) <= 0 && DecimalMoney::cmp($tax, DecimalMoney::sub((string) $approval->tax_amount, DecimalMoney::sum($credits->pluck('tax_amount')))) <= 0 && DecimalMoney::cmp($amount, $this->balances($w, $invoice)['outstanding']) <= 0, 422, 'Note exceeds approved or outstanding amount.');

        return $amount;
    }

    public function proposeNote(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, false, ['fin-01.getInvoice', 'fin-03.postInvoiceCredit'], 'note.propose.'.$id, $i, fn ($w) => $this->invoiceScope($w, $id), function ($w, $ctx) use ($r, $id, $i) {
            $this->guard($ctx['invoice'], $i['version'], ['approved']);
            $a = $this->repo->approvals($w, $ctx['invoice'])->where('id', $i['approval_id'])->first() ?? abort(404);
            $net = DecimalMoney::money($i['net_amount']);
            $tax = DecimalMoney::money($i['tax_amount']);
            $this->noteCheck($w, $ctx['invoice'], $a, $net, $tax);
            $ref = $this->reference($i['reference']);
            abort_if($this->repo->notes($w, $ctx['invoice'])->where('reference', $ref)->exists() || $this->repo->credits($w, $ctx['invoice'])->where('credit_ref', $ref)->exists(), 409, 'Duplicate note reference.');
            $note = $this->insert($w, 'managed_billing_notes', ['invoice_id' => $id, 'approval_id' => $a->id, 'created_by' => $w->membership_id, 'kind' => $i['kind'], 'reference' => $ref, 'effective_on' => $i['effective_on'], 'net_amount' => $net, 'tax_amount' => $tax, 'reason' => $i['reason']]);
            $this->audit($r, $w, $ctx['job']->site_id, 'billing_note', $note, 'note.proposed', $i['reason']);

            return $id;
        });
    }

    public function reviewNote(Request $r, object $w, string $id, string $note, array $i): string
    {
        return $this->write($r, $w, false, ['fin-01.getInvoice', 'fin-03.postInvoiceCredit'], 'note.review.'.$note, $i, fn ($w) => $this->invoiceScope($w, $id), function ($w, $ctx) use ($r, $id, $note, $i) {
            $n = $this->repo->notes($w, $ctx['invoice'])->where('id', $note)->first() ?? abort(404);
            $this->guard($n, $i['version'], ['proposed']);
            abort_if($this->same($n->created_by, $w->membership_id), 403, 'Independent reviewer required.');
            $fields = ['status' => 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason']];
            if ($i['decision'] === 'approve') {
                $a = $this->repo->approvals($w, $ctx['invoice'])->where('id', $n->approval_id)->first() ?? abort(409);
                $this->policy($w, $this->noteCheck($w, $ctx['invoice'], $a, (string) $n->net_amount, (string) $n->tax_amount));
                $fields['credit_id'] = $this->insert($w, 'invoice_credits', ['approval_id' => $a->id, 'credit_ref' => $n->reference, 'net_amount' => $n->net_amount, 'tax_amount' => $n->tax_amount, 'approved_by' => $w->membership_id, 'effective_on' => $n->effective_on, 'reason' => $n->reason]);
                $fields['status'] = 'approved';
                $this->bump($this->q($w, 'vendor_invoices')->where('id', $id), []);
            }
            $this->bump($this->repo->notes($w, $ctx['invoice'])->where('id', $note), $fields);
            $this->audit($r, $w, $ctx['job']->site_id, 'billing_note', $note, 'note.'.$i['decision'], $i['reason']);

            return $id;
        });
    }

    private function paymentCheck(object $w, object $invoice, string $ref, string $amount): void
    {
        abort_unless($invoice->status === 'approved' && DecimalMoney::cmp($amount,'0.00') > 0 && DecimalMoney::cmp($amount,$this->balances($w,$invoice)['outstanding']) <= 0,422,'Payment exceeds payable balance.');
        abort_if($this->q($w,'vendor_payments')->where('vendor_id',$invoice->vendor_id)->where('legal_entity_id',$invoice->legal_entity_id)->where('external_ref',$ref)->exists(),409,'Duplicate external reference.');
    }

    public function proposePayment(Request $r,object $w,string $id,array $i): string
    {
        return $this->write($r,$w,false,['fin-01.getInvoice', 'fin-04.recordExternalPayment'],'payment.propose.'.$id,$i,fn ($w) => $this->invoiceScope($w,$id),function ($w,$ctx) use ($r,$id,$i) {
            abort_if(SettlementService::enabled(),409,'Use the settlement module.');
            $this->guard($ctx['invoice'],$i['version'],['approved']);
            $ref = $this->reference($i['reference']);
            $amount = DecimalMoney::money($i['amount']);
            $this->paymentCheck($w,$ctx['invoice'],$ref,$amount);
            abort_if($this->repo->proposals($w,$ctx['invoice'])->where('reference',$ref)->exists(),409);
            $p = $this->insert($w,'managed_billing_payments',['invoice_id' => $id, 'created_by' => $w->membership_id, 'reference' => $ref, 'paid_on' => $i['paid_on'], 'amount' => $amount, 'reason' => $i['reason']]);
            $this->audit($r,$w,$ctx['job']->site_id,'billing_payment',$p,'payment.proposed',$i['reason']);

            return $id;
        });
    }

    public function reviewPayment(Request $r,object $w,string $id,string $payment,array $i): string
    {
        return $this->write($r,$w,false,['fin-01.getInvoice', 'fin-04.allocatePayment'],'payment.review.'.$payment,$i,fn ($w) => $this->invoiceScope($w,$id),function ($w,$ctx) use ($r,$id,$payment,$i) {
            $invoice = $ctx['invoice'];
            $p = $this->repo->proposals($w,$invoice)->where('id',$payment)->first() ?? abort(404);
            $this->guard($p,$i['version'],['proposed']);
            abort_if($this->same($p->created_by,$w->membership_id),403,'Independent reviewer required.');
            $fields = ['status' => 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason']];
            if ($i['decision'] === 'approve') {
                abort_if(SettlementService::enabled(),409,'Reject pending legacy proposal and use settlement.');
                $this->paymentCheck($w,$invoice,$p->reference,(string) $p->amount);
                $this->policy($w,(string) $p->amount);
                $pid = $this->insert($w,'vendor_payments',['vendor_id' => $invoice->vendor_id, 'legal_entity_id' => $invoice->legal_entity_id, 'external_ref' => $p->reference, 'paid_on' => $p->paid_on, 'currency' => 'INR', 'amount' => $p->amount, 'recorded_by' => $p->created_by, 'reason' => $p->reason, 'status' => 'posted']);
                $this->insert($w,'payment_allocations',['payment_id' => $pid, 'invoice_id' => $id, 'amount' => $p->amount]);
                $fields['payment_id'] = $pid;
                $fields['status'] = 'approved';
                $this->bump($this->q($w,'vendor_invoices')->where('id',$id),[]);
            }
            $this->bump($this->repo->proposals($w,$invoice)->where('id',$payment),$fields);
            $this->audit($r,$w,$ctx['job']->site_id,'billing_payment',$payment,'payment.'.$i['decision'],$i['reason']);

            return $id;
        });
    }
}
