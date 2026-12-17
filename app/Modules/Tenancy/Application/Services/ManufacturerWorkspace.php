<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Tenancy\Infrastructure\Models\OrganisationRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ManufacturerWorkspace
{
    public function __construct(private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    private function q(object $w, string $table)
    {
        return DB::table($table)->where('tenant_id', $w->tenant_id);
    }

    private function siteIds(object $w): array
    {
        return $this->access->sites($w)->pluck('id')->all();
    }

    private function scoped(object $w, string $kind)
    {
        $q = $this->q($w, OrganisationRecord::type($kind)['table']);
        if ($kind === 'sites') {
            $q->whereIn('id', $this->siteIds($w));
        }
        if ($kind === 'warehouses') {
            $q->whereIn('site_id', $this->siteIds($w));
        }

        return $q;
    }

    public function records(object $w, string $kind)
    {
        return $this->scoped($w, $kind)->orderBy('code')->orderBy('id')->paginate(20)->withQueryString();
    }

    public function record(object $w, string $kind, string $id): object
    {
        return $this->scoped($w, $kind)->where('id', $id)->first() ?? abort(404);
    }

    public function parents(object $w, string $kind)
    {
        if ($kind === 'entities') {
            return collect();
        }
        $parent = $kind === 'sites' ? 'entities' : 'sites';
        $type = OrganisationRecord::type($parent);

        return $this->scoped($w, $parent)->where('status', 'active')->orderBy('code')->get(['id', 'code', $type['name'].' as label']);
    }

    public function dashboard(object $w, $grants, ?string $site): array
    {
        $sites = $this->access->sites($w);
        $ids = $sites->pluck('id')->all();
        if ($site !== null) {
            abort_unless($sites->contains(fn ($s) => (string) $s->id === $site), 404);
            $ids = [$site];
        }
        $warehouses = $this->q($w, 'warehouses')->whereIn('site_id', $ids)->where('status', 'active')->count();
        $metrics = ['Authorised sites' => count($ids), 'Active warehouses' => $warehouses];
        $statuses = collect();
        if ($grants->contains('tenant.rpt-01.getDashboard')) {
            if ($grants->contains('tenant.job-01.listJobs')) {
                $jobs = $this->q($w, 'job_orders')->whereIn('site_id', $ids);
                $metrics['Job records'] = (clone $jobs)->count();
                $statuses = $jobs->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->orderBy('status')->get();
            }
            foreach (['dispatches' => ['tenant.dsp-01.listDispatchs', 'Dispatch records'], 'material_receipts' => ['tenant.rcv-01.listReceipts', 'Receipt records']] as $table => [$permission,$label]) {
                if (! $grants->contains($permission)) {
                    continue;
                }
                $metrics[$label] = $this->q($w, $table)->whereIn('job_id', $this->q($w, 'job_orders')->whereIn('site_id', $ids)->select('id'))->whereIn('warehouse_id', $this->q($w, 'warehouses')->whereIn('site_id', $ids)->select('id'))->count();
            }
        }
        // Own organisation changes only. No audit payloads or other actors' data.
        $recent = $this->q($w, 'audit_events')->where('membership_id', $w->membership_id)->where('action_code', 'like', 'manufacturer.%')->where(fn ($q) => $q->whereIn('site_id', $ids)->orWhereNull('site_id'))->select('action_code', 'occurred_at')->orderByDesc('id')->limit(8)->get();

        return compact('sites', 'metrics', 'statuses', 'recent', 'site');
    }

    public function notifications(object $w)
    {
        // A delivery register, not a new notification producer. Do not expose target IDs,
        // provider refs, error payloads or other members' deliveries.
        return $this->q($w, 'notification_deliveries')->where('recipient_id', $w->membership_id)->when(Schema::hasTable('managed_notification_messages'), fn ($q) => $q->whereNotIn('id', DB::table('managed_notification_messages')->where('tenant_id', $w->tenant_id)->select('delivery_id')))->select('id', 'channel', 'status', 'created_at', 'delivered_at')->orderByDesc('id')->paginate(20);
    }

    public function save(Request $r, object $w, string $kind, array $input, ?string $id = null): int|string
    {
        $type = OrganisationRecord::type($kind);

        return DB::transaction(function () use ($r, $w, $kind, $input, $id, $type) {
            abort_unless(DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
            abort_unless($this->sessions->valid($r) && $r->user()->email_verified_at && $r->user()->mfa_confirmed_at && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('manufacturer.write_mfa_minutes') * 60, 403, 'Sign in again and complete MFA before changing company settings.');
            $fresh = $this->access->resolve($r->user()->id, $w->slug);
            abort_unless((string) $fresh->membership_id === (string) $w->membership_id && $this->access->permissions($w->tenant_id, $w->membership_id)->contains(TeamCatalogue::OWNER), 403);
            $op = 'manufacturer.'.$kind.'.'.($id ?? 'create');
            $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
            $command = $this->q($w, 'idempotency_requests')->where('membership_id', $w->membership_id)->where('operation', $op)->where('request_key', $input['request_key']);
            if ($old = $command->lockForUpdate()->first()) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key already used with different data.');

                return $old->result_id;
            }
            $table = $type['table'];
            $parent = $type['parent'];
            $before = $id === null ? null : ($this->scoped($w, $kind)->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            if ($before) {
                abort_unless($before->status === 'active' && (string) $before->profile_version === (string) $input['version'], 409, 'Record changed or inactive. Reload the form.');
            }
            $data = [$type['name'] => $input['name'], 'updated_at' => now()];
            if (! $before) {
                $data['code'] = strtoupper($input['code']);
            }
            // Codes and parent relationships are immutable after creation to preserve future document lineage.
            if ($parent) {
                $parentId = $before ? $before->{$parent} : $input['parent_id'];
                $parentKind = $kind === 'sites' ? 'entities' : 'sites';
                abort_unless($this->scoped($w, $parentKind)->where('id', $parentId)->where('status', 'active')->exists(), 404);
                if (! $before) {
                    $data[$parent] = $parentId;
                }
            }
            if (! $before) {
                $duplicate = $this->q($w, $table)->where('code', $data['code']);
                if ($parent) {
                    $duplicate->where($parent, $data[$parent]);
                }
                if ($duplicate->exists()) {
                    throw ValidationException::withMessages(['code' => 'This code already exists in the selected organisation.']);
                }
            }
            if ($kind !== 'warehouses') {
                $data['address_json'] = json_encode(array_replace((array) json_decode($before?->address_json ?? '{}', true), ['line1' => $input['address'] ?? '', 'city' => $input['city'] ?? '', 'postal_code' => $input['postal_code'] ?? '']), JSON_THROW_ON_ERROR);
            }
            if ($kind === 'entities') {
                $data['gstin'] = isset($input['gstin']) ? strtoupper($input['gstin']) : null;
            }
            if ($before) {
                $data['profile_version'] = DB::raw('profile_version+1');
                $this->q($w, $table)->where('id', $id)->update($data);
                $result = $id;
            } else {
                $result = DB::table($table)->insertGetId($data + ['tenant_id' => $w->tenant_id, 'status' => 'active']);
                if ($kind === 'sites') {
                    DB::table('membership_sites')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'site_id' => $result]);
                }
            }
            $after = $this->q($w, $table)->where('id', $result)->first();
            DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $kind === 'sites' ? $result : ($kind === 'warehouses' ? $after->site_id : null), 'action_code' => 'manufacturer.'.$kind.'.'.($before ? 'updated' : 'created'), 'resource_type' => $table, 'resource_id' => $result, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now(), 'reason' => $input['reason'], 'before_json' => $before ? json_encode(['version' => $before->profile_version]) : null, 'after_json' => json_encode(['version' => $after->profile_version])]);
            DB::table('idempotency_requests')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'operation' => $op, 'request_key' => $input['request_key'], 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'organisation', 'result_id' => $result, 'expires_at' => now()->addDays(7)]);

            return $result;
        }, 3);
    }
}
