<?php

namespace App\Modules\Reporting\Application;

use App\Modules\Billing\Application\DecimalMoney as M;
use App\Modules\Reporting\Infrastructure\ReportRepository as Repo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class ReportWorkflow
{
    public function __construct(private Repo $repo, private ReportAccess $access, private ReportService $reports) {}

    private function insert(object $w, string $t, array $d): int
    {
        return DB::table($t)->insertGetId($d + ['tenant_id' => $w->tenant_id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function update($q, array $d): void
    {
        $q->update($d + ['updated_at' => now()]);
    }

    private function bump($q, array $d): void
    {
        $this->update($q, $d + ['row_version' => DB::raw('row_version+1')]);
    }

    private function audit(Request $r, object $w, string $op, string $type, $id, string $reason): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'action_code' => 'mis.'.$op, 'resource_type' => $type, 'resource_id' => $id, 'correlation_id' => (string) Str::uuid(), 'reason' => $reason, 'occurred_at' => now()]);
    }

    private function write(Request $r, object $w, array $perms, string $op, array $i, \Closure $scope, \Closure $action): string
    {
        return DB::transaction(function () use ($r, $w, $perms, $op, $i, $scope, $action) {
            abort_unless(ReportAccess::enabled() && DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
            $w = $this->access->fresh($r, $w);
            foreach ($perms as $p) {
                $this->access->assertPermission($w, $p);
            }$c = $scope($w);
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $hash = hash('sha256', json_encode($i, JSON_THROW_ON_ERROR));
            $operation = 'mis.'.$op;
            $before = $this->repo->q($w, 'idempotency_requests')->where('membership_id', $w->membership_id)->where('operation', $operation)->where('request_key', $key)->first();
            if ($before) {
                abort_unless($before->status === 'completed' && hash_equals($before->payload_hash, $hash), 409, 'Request key reused.');

                return (string) $before->result_id;
            }
            $id = $action($w, $c);
            $this->insert($w, 'idempotency_requests', ['membership_id' => $w->membership_id, 'operation' => $operation, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'mis', 'result_id' => $id, 'expires_at' => now()->addDays(7)]);

            return (string) $id;
        }, 3);
    }

    public function saveFilter(Request $r, object $w, string $code, array $f, string $name): string
    {
        return $this->write($r, $w, ['rpt-01.createSavedFilter'], 'filter.save', [$code, $f, $name], function ($w) use ($code, $f) {
            $this->access->authorizeReport($w, $code, $f);

            return null;
        }, function ($w) use ($r, $code, $f, $name) {
            $q = $this->repo->filters($w);
            abort_if($q->count() >= 50, 409, 'Saved filter limit reached.');
            abort_if($q->where('report_code', 'mis.'.$code)->where('name', $name)->exists(), 409, 'Filter name already exists.');
            $id = $this->insert($w, 'saved_report_filters', ['membership_id' => $w->membership_id, 'report_code' => 'mis.'.$code, 'name' => $name, 'filters_json' => json_encode($f, JSON_THROW_ON_ERROR)]);
            $this->audit($r, $w, 'filter.saved', 'saved_filter', $id, 'Private filter saved');

            return $id;
        });
    }

    public function filter(object $w, string $id): array
    {
        $this->access->assertPermission($w, 'rpt-01.getSavedFilter');
        $record = $this->repo->filters($w)->where('id', $id)->first() ?? abort(404);
        $code = substr($record->report_code, 4);
        $f = $this->reports->filters($code, json_decode($record->filters_json, true, 512, JSON_THROW_ON_ERROR));
        $this->access->authorizeReport($w, $code, $f);

        return compact('record', 'code', 'f');
    }

    public function deleteFilter(Request $r, object $w, string $id): string
    {
        return $this->write($r, $w, ['rpt-01.updateSavedFilter'], 'filter.delete.'.$id, [$id], function ($w) use ($id) {
            // Scope by owner even after a report or site grant was removed; deleting a private filter never exposes contents.
            return $this->repo->filters($w)->where('id', $id);
        }, function ($w, $q) use ($r, $id) {
            abort_unless($q->exists(), 404);
            $q->delete();
            $this->audit($r, $w, 'filter.deleted', 'saved_filter', $id, 'Private filter removed');

            return $id;
        });
    }

    public function createSchedule(Request $r, object $w, string $code, array $f, array $i): string
    {
        return $this->write($r, $w, ['rpt-05.manageSchedules'], 'schedule.create', [$code, $f, $i], function ($w) use ($code, $f) {
            $this->access->authorizeReport($w, $code, $f);

            return null;
        }, function ($w) use ($r, $code, $f, $i) {
            abort_if($this->repo->schedules($w)->where('status', '!=', 'retired')->count() >= config('mis.max_schedules_per_membership'), 409, 'Schedule limit reached.');
            $id = $this->insert($w, 'managed_mis_schedules', ['membership_id' => $w->membership_id, 'site_id' => $f['site_id'], 'report_code' => $code, 'name' => $i['name'], 'filters_json' => json_encode($f, JSON_THROW_ON_ERROR), 'cadence' => $i['cadence'], 'lookback_days' => $i['lookback_days'], 'next_run_at' => now()->addMinute()]);
            $this->audit($r, $w, 'schedule.created', 'mis_schedule', $id, 'Private in-app schedule created');

            return $id;
        });
    }

    public function updateSchedule(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, ['rpt-05.manageSchedules'], 'schedule.update.'.$id, $i, function ($w) use ($id) {
            return $this->repo->schedules($w)->where('id', $id)->first() ?? abort(404);
        }, function ($w, $s) use ($r, $id, $i) {
            abort_unless($s->status !== 'retired' && (int) $s->row_version === (int) $i['version'], 409, 'Schedule changed.');
            if ($i['status'] === 'active') {
                $f = json_decode($s->filters_json, true, 512, JSON_THROW_ON_ERROR);
                $this->access->authorizeReport($w, $s->report_code, $f);
            }
            $d = ['status' => $i['status']];
            if ($i['status'] === 'active') {
                $d['next_run_at'] = now()->addMinute();
            }
            $this->bump($this->repo->schedules($w)->where('id', $id), $d);
            $this->audit($r, $w, 'schedule.updated', 'mis_schedule', $id, 'Schedule '.$i['status']);

            return $id;
        });
    }

    public function runSnapshot(object $w, string $id): array
    {
        $this->access->assertPermission($w, 'rpt-05.manageSchedules');
        $run = $this->repo->runs($w)->where('id', $id)->first() ?? abort(404);
        $f = json_decode($run->filters_json, true, 512, JSON_THROW_ON_ERROR);
        $this->access->authorizeReport($w, $run->report_code, $f);
        abort_unless((string) $run->site_id === (string) $f['site_id'] && $run->status === 'completed' && $run->snapshot_json && $run->expires_at > now()->format('Y-m-d H:i:s.u'), 404, 'Run unavailable or expired.');

        return json_decode($run->snapshot_json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function proposeCost(Request $r, object $w, array $i): string
    {
        $f = ['site_id' => (string) $i['site_id']];

        return $this->write($r, $w, ['rpt-05.manageCostInputs'], 'cost.propose', $i, function ($w) use ($f, $i) {
            $this->access->authorizeReport($w, 'margin', $f);

            return $this->repo->jobs($w, $f)->where('id', $i['job_id'])->where('status', 'closed')->first() ?? abort(404);
        }, function ($w, $j) use ($r, $i, $f) {
            $q = $this->repo->costEstimates($w, $f)->where('job_id', $j->id);
            abort_if((clone $q)->where('status', 'proposed')->exists(), 409, 'Review pending assumptions first.');
            $id = $this->insert($w, 'managed_mis_cost_estimates', ['job_id' => $j->id, 'created_by' => $w->membership_id, 'version' => (int) ((clone $q)->max('version')) + 1, 'revenue_net' => M::money($i['revenue_net']), 'other_cost_net' => M::money($i['other_cost_net']), 'reason' => $i['reason']]);
            $this->audit($r, $w, 'cost.proposed', 'mis_estimate', $id, $i['reason']);

            return $id;
        });
    }

    public function reviewCost(Request $r, object $w, string $id, array $i): string
    {
        $f = ['site_id' => (string) $i['site_id']];

        return $this->write($r, $w, ['rpt-05.approveCostInputs'], 'cost.review.'.$id, $i, function ($w) use ($f, $id) {
            $this->access->authorizeReport($w, 'margin', $f);

            return $this->repo->costEstimates($w, $f)->where('id', $id)->first() ?? abort(404);
        }, function ($w, $e) use ($r, $id, $i, $f) {
            abort_unless($e->status === 'proposed' && (int) $e->row_version === (int) $i['version'], 409, 'Estimate changed.');
            abort_if((string) $e->created_by === (string) $w->membership_id, 403, 'Independent reviewer required.');
            abort_unless($this->repo->jobs($w, $f)->where('id', $e->job_id)->where('status', 'closed')->exists(), 409, 'Job no longer closed.');
            $d = ['status' => 'rejected', 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason']];
            if ($i['decision'] === 'approve') {
                abort_if($this->repo->q($w, 'approval_policies')->whereIn('status', ['active', 'approved'])->exists(), 409, 'Configured approval policy requires reviewed integration.');
                $this->bump($this->repo->costEstimates($w, $f)->where('job_id', $e->job_id)->where('status', 'active'), ['status' => 'retired']);
                $d['status'] = 'active';
            }
            $this->bump($this->repo->costEstimates($w, $f)->where('id', $id), $d);
            $this->audit($r, $w, 'cost.'.$i['decision'], 'mis_estimate', $id, $i['reason']);

            return $id;
        });
    }

    // No external dispatch. A schedule runs as its current authorized owner, with one private bounded snapshot per due slot.
    public function runDue(): array
    {
        if (! ReportAccess::enabled() || ! config('mis.scheduler_enabled')) {
            return ['completed' => 0, 'failed' => 0];
        }
        $done = $failed = 0;
        $ids = DB::table('managed_mis_schedules')->where('status', 'active')->where('next_run_at', '<=', now())->orderBy('next_run_at')->limit((int) config('mis.scheduler_batch'))->get(['id', 'tenant_id']);
        foreach ($ids as $candidate) {
            try {
                $ran = DB::transaction(function () use ($candidate) {
                    DB::table('tenants')->where('id', $candidate->tenant_id)->lockForUpdate()->first();
                    $q = DB::table('managed_mis_schedules')->where('tenant_id', $candidate->tenant_id)->where('id', $candidate->id);
                    $s = (clone $q)->where('status', 'active')->where('next_run_at', '<=', now())->lockForUpdate()->first();
                    if (! $s) {
                        return false;
                    }
                    $w = $this->access->scheduledOwner($s);
                    $f = json_decode($s->filters_json, true, 512, JSON_THROW_ON_ERROR);
                    abort_unless((string) $s->site_id === (string) $f['site_id'], 409);
                    $info = ReportCatalog::info($s->report_code);
                    if ($info[2]) {
                        $look = (int) $s->lookback_days;
                        abort_unless($look >= 1 && $look <= config('mis.max_days'), 409);
                        $f['to'] = now()->toDateString();
                        $f['from'] = now()->subDays($look - 1)->toDateString();
                    }
                    $report = $this->reports->run($w, $s->report_code, $f);
                    $json = json_encode($report, JSON_THROW_ON_ERROR);
                    $this->insert($w, 'managed_mis_runs', ['schedule_id' => $s->id, 'membership_id' => $s->membership_id, 'site_id' => $s->site_id, 'report_code' => $s->report_code, 'scheduled_for' => $s->next_run_at, 'filters_json' => json_encode($report['filters'], JSON_THROW_ON_ERROR), 'snapshot_json' => $json, 'status' => 'completed', 'expires_at' => now()->addDays(config('mis.retention_days'))]);
                    $next = match ($s->cadence) {
                        'daily' => now()->addDay(),'weekly' => now()->addWeek(),default => abort(409)
                    };
                    $this->bump($q, ['next_run_at' => $next]);

                    return true;
                }, 3);
                $done += (int) $ran;
            } catch (Throwable $e) {
                // The failed generation transaction was rolled back. Pause only a still-due slot; no exception text or sensitive payload is persisted.
                DB::transaction(function () use ($candidate, &$failed) {
                    DB::table('tenants')->where('id', $candidate->tenant_id)->lockForUpdate()->first();
                    $q = DB::table('managed_mis_schedules')->where('tenant_id', $candidate->tenant_id)->where('id', $candidate->id);
                    $s = (clone $q)->where('status', 'active')->where('next_run_at', '<=', now())->lockForUpdate()->first();
                    if (! $s) {
                        return;
                    }
                    DB::table('managed_mis_runs')->insertOrIgnore(['tenant_id' => $s->tenant_id, 'schedule_id' => $s->id, 'membership_id' => $s->membership_id, 'site_id' => $s->site_id, 'report_code' => $s->report_code, 'scheduled_for' => $s->next_run_at, 'filters_json' => $s->filters_json, 'status' => 'failed', 'error_code' => 'report_unavailable', 'expires_at' => now()->addDays(config('mis.retention_days')), 'created_at' => now(), 'updated_at' => now()]);
                    $this->bump($q, ['status' => 'paused']);
                    $failed++;
                }, 3);
            }
        }
        DB::table('managed_mis_runs')->where('status', 'completed')->where('expires_at', '<=', now())->limit(100)->update(['snapshot_json' => null, 'status' => 'expired', 'updated_at' => now()]);

        return ['completed' => $done, 'failed' => $failed];
    }
}
