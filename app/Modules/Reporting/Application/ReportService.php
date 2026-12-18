<?php

namespace App\Modules\Reporting\Application;

use App\Modules\Billing\Application\BillingService;
use App\Modules\Billing\Application\DecimalMoney as M;
use App\Modules\Billing\Infrastructure\BillingRepository;
use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Reporting\Infrastructure\ReportRepository as Repo;
use App\Modules\Settlement\Infrastructure\SettlementRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ReportService
{
    public function __construct(private Repo $repo, private ReportAccess $access, private BillingService $billing, private BillingRepository $billRepo, private SettlementRepository $settlement) {}

    public function filters(string $code, array $input, bool $vendor = false): array
    {
        $info = ReportCatalog::info($code);
        $rules = [];
        if (! $vendor) {
            $rules['site_id'] = ['required', JobService::ID];
        }
        if (! $vendor && $info[3]) {
            $rules['vendor_id'] = ['nullable', JobService::ID];
        }
        if ($info[2]) {
            $rules['from'] = 'required|date_format:Y-m-d|before_or_equal:today';
            $rules['to'] = 'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:today';
        }
        $f = Validator::make($input, $rules)->validate();
        if ($info[2]) {
            abort_if((int) (new \DateTimeImmutable($f['from']))->diff(new \DateTimeImmutable($f['to']))->days + 1 > config('mis.max_days'), 422, 'Maximum date range is 366 days.');
        }
        if (isset($f['site_id'])) {
            $f['site_id'] = (string) $f['site_id'];
        }if (isset($f['vendor_id'])) {
            $f['vendor_id'] = (string) $f['vendor_id'];
        }

        return $f;
    }

    public function run(object $w, string $code, array $input, bool $vendor = false): array
    {
        $f = $this->filters($code, $input, $vendor);
        $info = ReportCatalog::info($code);
        if ($vendor) {
            abort_unless($code === 'vendors' && isset($w->vendor_id), 403);
        } else {
            $this->access->authorizeReport($w, $code, $f);
        }

        return DB::transaction(function () use ($w, $code, $f, $info, $vendor) {
            $data = match ($code) {
                'jobs' => $this->jobReport($w, $f),'vendors' => $this->vendorReport($w, $f, $vendor),'inventory' => $this->inventoryReport($w, $f),'quality' => $this->qualityReport($w, $f),'material' => $this->materialReport($w, $f),'payables' => $this->payableReport($w, $f),'margin' => $this->marginReport($w, $f)
            };
            abort_if(count($data['rows']) > config('mis.max_rows'), 409, 'Report row cap exceeded. Narrow filters.');
            $data += ['code' => $code, 'title' => $info[0], 'filters' => $f, 'generated_at' => now()->toIso8601String()];
            abort_if(strlen(json_encode($data, JSON_THROW_ON_ERROR)) > config('mis.max_snapshot_bytes'), 409, 'Report size cap exceeded.');

            return $data;
        });
    }

    private function present(array $columns, array $rows, array $metrics, string $note): array
    {
        return compact('columns', 'rows', 'metrics', 'note');
    }

    private function status(object $j, ?object $rev): string
    {
        if (! $rev?->due_date) {
            return 'no_due_date';
        }
        if ($j->status === 'closed') {
            if (! $j->closed_at) {
                return 'no_closed_date';
            }

            return substr($j->closed_at, 0, 10) <= $rev->due_date ? 'closed_on_time' : 'closed_late';
        }
        if (in_array($j->status, ['draft', 'cancelled', 'rejected'], true)) {
            return 'not_applicable';
        }

        return $rev->due_date < now()->toDateString() ? 'open_overdue' : 'open_not_due';
    }

    private function vendorName(object $w, $id): string
    {
        return $this->repo->q($w, 'vendors')->where('id', $id)->value('display_name') ?? abort(409, 'Missing vendor.');
    }

    private function percentage(int|string $n, int|string $d, int $scale = 0): ?string
    {
        if (bccomp((string) $d, '0', $scale) === 0) {
            return null;
        }

        return bcdiv(bcmul((string) $n, '100', $scale + 2), (string) $d, 2);
    }

    private function jobReport(object $w, array $f): array
    {
        $rows = [];
        $closed = $overdue = 0;
        foreach ($this->repo->bounded($this->repo->cohort($w, $f)->orderBy('id')) as $j) {
            $rev = $this->repo->approvedRevision($w, $j);
            $status = $this->status($j, $rev);
            $closed += (int) ($j->status === 'closed');
            $overdue += (int) ($status === 'open_overdue');
            $rows[] = ['job_id' => (string) $j->id, 'vendor' => $this->vendorName($w, $j->vendor_id), 'created' => substr($j->created_at, 0, 10), 'status' => $j->status, 'due' => $rev?->due_date, 'closed' => $j->closed_at ? substr($j->closed_at, 0, 10) : null, 'delivery' => $status];
        }

        return $this->present(['job_id' => 'Job ID', 'vendor' => 'Vendor', 'created' => 'Created', 'status' => 'Current state', 'due' => 'Approved due date', 'closed' => 'Closed date', 'delivery' => 'Delivery status'], $rows, ['Jobs in cohort' => count($rows), 'Currently closed' => $closed, 'Open overdue' => $overdue], 'Jobs created in selected UTC date cohort; current status and latest approved due date at report time. Not historical status at period end.');
    }

    private function vendorReport(object $w, array $f, bool $vendor): array
    {
        $groups = [];
        foreach ($this->repo->bounded($this->repo->cohort($w, $f, $vendor)->orderBy('id')) as $j) {
            $id = (string) $j->vendor_id;
            $g = $groups[$id] ?? ['vendor' => $this->vendorName($w, $id), 'jobs' => 0, 'closed' => 0, 'dated_closed' => 0, 'on_time' => 0, 'late' => 0, 'open_overdue' => 0];
            $g['jobs']++;
            $g['closed'] += (int) ($j->status === 'closed');
            $s = $this->status($j, $this->repo->approvedRevision($w, $j));
            if (in_array($s, ['closed_on_time', 'closed_late'], true)) {
                $g['dated_closed']++;
                $g[$s === 'closed_on_time' ? 'on_time' : 'late']++;
            }$g['open_overdue'] += (int) ($s === 'open_overdue');
            $groups[$id] = $g;
        }
        $rows = [];
        foreach ($groups as $g) {
            $g['on_time_percent'] = $this->percentage($g['on_time'], $g['dated_closed']);
            $rows[] = $g;
        }

        return $this->present(['vendor' => 'Vendor', 'jobs' => 'Jobs', 'closed' => 'Closed', 'dated_closed' => 'Closed with due date', 'on_time' => 'On time', 'late' => 'Late', 'open_overdue' => 'Open overdue', 'on_time_percent' => 'On time %'], $rows, ['Vendors' => count($rows), 'Jobs' => array_sum(array_column($rows, 'jobs'))], 'On-time denominator: closed jobs with an approved due date; missing due dates excluded; vendor portal includes only published assigned jobs. No ranking across incomparable UOMs.');
    }

    private function inventoryReport(object $w, array $f): array
    {
        $rows = [];
        $unknown = 0;
        $age = ['0–30 days' => 0, '31–60 days' => 0, '61–90 days' => 0, 'Over 90 days' => 0, 'Unknown age' => 0];
        $today = now()->toDateString();
        foreach ($this->repo->bounded($this->repo->inventory($w, $f)) as $b) {
            $loc = $this->repo->q($w, 'stock_locations')->where('id', $b->location_id)->where('site_id', $f['site_id'])->first() ?? abort(409);
            $batch = $this->repo->q($w, 'item_batches')->where('id', $b->batch_id)->first() ?? abort(409);
            $item = $this->repo->q($w, 'items')->where('id', $batch->item_id)->first() ?? abort(409);
            $uom = $this->repo->q($w, 'uoms')->where('id', $item->base_uom_id)->value('code') ?? abort(409);
            Q::units((string) $b->quantity);
            Q::units((string) $b->reserved_qty);
            abort_if(bccomp((string) $b->reserved_qty, (string) $b->quantity, 6) > 0, 409, 'Invalid stock balance.');
            $days = $batch->manufactured_on && $batch->manufactured_on <= $today ? (int) (new \DateTimeImmutable($batch->manufactured_on))->diff(new \DateTimeImmutable($today))->days : null;
            $bucket = match (true) {
                $days === null => 'Unknown age',$days <= 30 => '0–30 days',$days <= 60 => '31–60 days',$days <= 90 => '61–90 days',default => 'Over 90 days'
            };
            $age[$bucket]++;
            $rows[] = ['sku' => $item->sku, 'lot' => $batch->lot_no, 'location' => $loc->code, 'uom' => $uom, 'quantity' => (string) $b->quantity, 'reserved' => (string) $b->reserved_qty, 'available' => bcsub((string) $b->quantity, (string) $b->reserved_qty, 6), 'manufactured' => $batch->manufactured_on, 'age_days' => $days, 'bucket' => $bucket];
        }

        return $this->present(['sku' => 'SKU', 'lot' => 'Batch', 'location' => 'Location', 'uom' => 'Base UOM', 'quantity' => 'On hand', 'reserved' => 'Reserved', 'available' => 'Available', 'manufactured' => 'Manufactured date', 'age_days' => 'Batch age days', 'bucket' => 'Batch age bucket'], $rows, ['Stock positions' => count($rows)] + $age, 'Current positive warehouse-available stock by batch and location. Age is manufacture-date age, not receipt/FIFO residence time. Missing or future date = unknown. Metrics count positions, not summed quantities across units.');
    }

    private function qualityReport(object $w, array $f): array
    {
        $rows = [];
        $complete = 0;
        foreach ($this->repo->bounded($this->repo->receiptLines($w, $f)) as $l) {
            $r = $this->repo->q($w, 'material_receipts')->where('id', $l->receipt_id)->first() ?? abort(409);
            $j = $this->repo->jobs($w, $f)->where('id', $r->job_id)->first() ?? abort(409);
            $unit = $this->repo->q($w, 'uoms')->where('id', $l->uom_id)->value('code') ?? abort(409);
            $snap = json_decode($l->item_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $a = $rej = '0.000000';
            $decisions = $this->repo->q($w, 'qc_dispositions')->where('receipt_line_id', $l->id)->limit(2)->get();
            abort_if($decisions->count() > 1, 409, 'Multiple QC decisions need reconciliation.');
            foreach ($decisions as $d) {
                abort_if((int) $d->reversal_flag === 1 || $d->original_disposition_id !== null, 409, 'Unsupported QC reversal; reconcile before reporting.');
                abort_unless($this->repo->q($w, 'qc_inspections')->where('id', $d->inspection_id)->where('receipt_line_id', $l->id)->where('status', 'posted')->exists(), 409, 'QC inspection not posted.');
                Q::units((string) $d->accepted_qty);
                Q::units((string) $d->rejected_qty);
                $a = bcadd($a, (string) $d->accepted_qty, 6);
                $rej = bcadd($rej, (string) $d->rejected_qty, 6);
            }
            Q::units((string) $l->base_quantity);
            $decided = bcadd($a, $rej, 6);
            abort_if(bccomp($decided, (string) $l->base_quantity, 6) > 0, 409, 'QC quantity exceeds receipt.');
            $pending = bcsub((string) $l->base_quantity, $decided, 6);
            abort_if($decisions->isNotEmpty() && bccomp($pending, '0', 6) !== 0, 409, 'Partial QC decision unsupported.');
            $complete += (int) (bccomp($pending, '0', 6) === 0);
            // Prior managed receipts are base-UOM only. Refuse other conversions.
            abort_unless(bccomp((string) $l->factor_to_base, '1', 8) === 0, 409, 'Unsupported converted receipt.');
            $rows[] = ['receipt_id' => (string) $r->id, 'job_id' => (string) $j->id, 'vendor' => $this->vendorName($w, $j->vendor_id), 'date' => $r->received_on, 'sku' => $snap['sku'] ?? '', 'uom' => $unit, 'received' => (string) $l->base_quantity, 'accepted' => $a, 'rejected' => $rej, 'pending' => $pending, 'rejection_percent' => $this->percentage($rej, $decided, 6)];
        }

        return $this->present(['receipt_id' => 'Receipt', 'job_id' => 'Job ID', 'vendor' => 'Vendor', 'date' => 'Received on', 'sku' => 'SKU', 'uom' => 'Base UOM', 'received' => 'Received', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'pending' => 'Undecided', 'rejection_percent' => 'Rejected % decided'], $rows, ['Receipt lines' => count($rows), 'Fully decided lines' => $complete], 'Posted managed receipts received in date range, current QC dispositions. Rejection denominator accepted + rejected, zero denominator is blank. Unsupported QC reversals fail closed.');
    }

    private function materialReport(object $w, array $f): array
    {
        $rows = [];
        $jobs = 0;
        foreach ($this->repo->bounded($this->repo->cohort($w, $f)->where('status', 'closed')->orderBy('id')) as $j) {
            $s = $this->repo->closure($w, $j);
            $jobs++;
            foreach ($s['allocations'] as $a) {
                abort_unless(($a['integrity'] ?? null) === [] && ($a['blockers'] ?? null) === [], 409, 'Unsupported closure allocation.');
                abort_unless(bccomp(bcadd($a['process_loss'], $a['vendor_scrap'], 6), $a['pre_terminal'], 6) === 0, 409, 'Terminal breakdown inconsistent.');
                $loss = bcadd($a['pre_terminal'], $a['qc_scrap'], 6);
                $rows[] = ['job_id' => (string) $j->id, 'allocation_id' => $a['allocation_id'], 'sku' => $a['sku'], 'lot' => $a['lot'], 'uom' => $a['unit'], 'issued' => $a['issued'], 'received' => $a['received'], 'accepted' => $a['accepted'], 'rejected' => $a['rejected'], 'pre_terminal' => $a['pre_terminal'], 'process_loss' => $a['process_loss'], 'vendor_scrap' => $a['vendor_scrap'], 'qc_scrap' => $a['qc_scrap'], 'terminal_total' => $loss, 'terminal_percent' => $this->percentage($loss, $a['issued'], 6)];
                abort_if(count($rows) > config('mis.max_rows'), 409, 'Report row cap exceeded.');
            }
        }

        return $this->present(['job_id' => 'Job ID', 'allocation_id' => 'Allocation', 'sku' => 'SKU', 'lot' => 'Batch', 'uom' => 'Base UOM', 'issued' => 'Issued', 'received' => 'Received', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'pre_terminal' => 'Pre-receipt terminal total', 'process_loss' => 'Process loss', 'vendor_scrap' => 'Vendor scrap', 'qc_scrap' => 'QC scrap', 'terminal_total' => 'Terminal loss / scrap', 'terminal_percent' => 'Terminal % issued'], $rows, ['Closed jobs' => $jobs, 'Allocation rows' => count($rows)], 'Approved immutable closure snapshot for jobs created in cohort. Terminal loss/scrap is reported separately from rejection and is not a measured production consumption or yield ratio.');
    }

    private function payableReport(object $w, array $f): array
    {
        $q = $this->billRepo->invoices($w)->where('status', 'approved')->where('currency', 'INR')->whereIn('id', $this->repo->q($w, 'managed_vendor_invoices')->where('site_id', $f['site_id'])->select('invoice_id'));
        if (! empty($f['vendor_id'])) {
            $q->where('vendor_id', $f['vendor_id']);
        }
        $rows = [];
        $summary = ['Approved gross INR' => '0.00', 'Reducing notes INR' => '0.00', 'Allocated INR' => '0.00', 'Outstanding INR' => '0.00'];
        $buckets = array_fill_keys(['Unscheduled', 'Not overdue', '1–30 days', '31–60 days', '61–90 days', 'Over 90 days'], '0.00');
        $today = now()->toDateString();
        foreach ($this->repo->bounded($q->orderBy('id')) as $i) {
            $b = $this->billing->balances($w, $i);
            $s = $this->settlement->activeSchedule($w, $i);
            $days = $s ? (int) (new \DateTimeImmutable($s->due_on))->diff(new \DateTimeImmutable($today))->format('%r%a') : null;
            $bucket = match (true) {
                $days === null => 'Unscheduled',$days <= 0 => 'Not overdue',$days <= 30 => '1–30 days',$days <= 60 => '31–60 days',$days <= 90 => '61–90 days',default => 'Over 90 days'
            };
            foreach (['gross' => 'Approved gross INR', 'credited' => 'Reducing notes INR', 'paid' => 'Allocated INR', 'outstanding' => 'Outstanding INR'] as $k => $label) {
                $summary[$label] = M::add($summary[$label], $b[$k]);
            }$buckets[$bucket] = M::add($buckets[$bucket], $b['outstanding']);
            $rows[] = ['invoice_id' => (string) $i->id, 'reference' => $i->invoice_ref, 'vendor' => $this->vendorName($w, $i->vendor_id), 'invoice_date' => $i->invoice_date, 'gross' => $b['gross'], 'credits' => $b['credited'], 'allocated' => $b['paid'], 'outstanding' => $b['outstanding'], 'due' => $s?->due_on, 'age' => $bucket];
        }

        return $this->present(['invoice_id' => 'Invoice ID', 'reference' => 'Invoice reference', 'vendor' => 'Vendor', 'invoice_date' => 'Invoice date', 'gross' => 'Gross INR', 'credits' => 'Notes INR', 'allocated' => 'Allocated INR', 'outstanding' => 'Open INR', 'due' => 'Due date', 'age' => 'Ageing'], $rows, $summary + $buckets, 'Current approved managed INR invoices for one site; payment reversals are included by shared billing projection. Site report excludes unapplied legal-entity-level advances. Not a historical AP ledger.');
    }

    private function marginReport(object $w, array $f): array
    {
        $rows = [];
        $complete = 0;
        $total = '0.00';
        foreach ($this->repo->bounded($this->repo->cohort($w, $f)->where('status', 'closed')->orderBy('id')) as $j) {
            $costs = $this->repo->costEstimates($w, $f)->where('job_id', $j->id)->where('status', 'active')->limit(2)->get();
            abort_if($costs->count() > 1, 409, 'Conflicting cost estimates.');
            $cost = $costs->first();
            $lines = $this->billing->closedLines($w, $j);
            $elig = $this->billRepo->eligibilities($w, $j)->get();
            $expected = '0.00';
            $covered = true;
            foreach ($lines as $id => $l) {
                $matched = $elig->where('job_revision_line_id', $id);
                if ($matched->count() !== 1) {
                    $covered = false;

                    continue;
                }$e = $matched->first();
                abort_unless($e->reversal_of_id === null && $e->currency === 'INR' && $e->billing_basis === $l['basis'] && bccomp((string) $e->quantity, $l['max_qty'], 6) <= 0 && M::rate((string) $e->unit_rate) === M::rate($l['unit_rate']) && M::cmp((string) $e->eligible_amount, M::line((string) $e->quantity, (string) $e->unit_rate)) === 0, 409, 'Eligibility evidence inconsistent.');
                $expected = M::add($expected, (string) $e->eligible_amount);
            }
            $covered = $covered && count($lines) > 0 && $elig->count() === count($lines);
            $actual = '0.00';
            foreach ($this->billRepo->invoices($w)->where('status', 'approved')->whereIn('id', $this->repo->q($w, 'managed_vendor_invoices')->where('job_id', $j->id)->select('invoice_id'))->get() as $i) {
                $this->billing->balances($w, $i);
                $actual = M::add($actual, (string) $i->net_amount);
            }
            $profit = null;
            $percent = null;
            if ($cost && $covered) {
                $revenue = M::money((string) $cost->revenue_net);
                $out = M::add($expected, (string) $cost->other_cost_net);
                $profit = bcsub($revenue, $out, 2);
                $percent = $revenue === '0.00' ? null : bcdiv(bcmul($profit, '100', 4), $revenue, 2);
                $complete++;
            }
            $rows[] = ['job_id' => (string) $j->id, 'vendor' => $this->vendorName($w, $j->vendor_id), 'expected_vendor' => $covered ? $expected : null, 'approved_vendor_net' => $actual, 'revenue' => $cost?->revenue_net, 'other_cost' => $cost?->other_cost_net, 'estimate' => $profit, 'margin_percent' => $percent, 'status' => ! $covered ? 'Incomplete eligibility' : (! $cost ? 'No approved assumptions' : 'Estimated'), 'assumption_version' => $cost?->version];
        }

        return $this->present(['job_id' => 'Job ID', 'vendor' => 'Vendor', 'expected_vendor' => 'Eligible vendor net INR', 'approved_vendor_net' => 'Approved billed net INR', 'revenue' => 'Estimated revenue net INR', 'other_cost' => 'Estimated other cost INR', 'estimate' => 'Estimated contribution INR', 'margin_percent' => 'Estimated margin %', 'status' => 'Coverage', 'assumption_version' => 'Assumptions version'], $rows, ['Closed jobs' => count($rows), 'Complete estimates' => $complete], 'Estimated contribution only: independently approved manually supplied revenue less other estimated cost and frozen eligible vendor net. Not actual profitability, tax-inclusive cost or GL. Missing coverage/assumptions blank.');
    }
}
