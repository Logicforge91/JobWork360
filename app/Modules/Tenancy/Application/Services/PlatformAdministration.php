<?php

namespace App\Modules\Tenancy\Application\Services;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlatformAdministration
{
    public function __construct(private PlatformAccess $access) {}

    private function command(Request $r, string $permission, string $action, array $data, callable $write): string
    {
        // Canonical validated payload, including target ID. Do not store raw form data or secrets.
        $key = $data['request_key'];
        unset($data['request_key']);
        ksort($data);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($r, $permission, $action, $data, $key, $hash, $write) {
                $this->access->assert($r, $permission, true);
                $q = DB::table('platform_commands')->where('actor_user_id', $r->user()->id)->where('action_code', $action)->where('request_key', $key);
                $prior = $q->lockForUpdate()->first();
                if ($prior) {
                    abort_unless(hash_equals($prior->payload_hash, $hash), 409, 'Request key already used with a different payload.');

                    return $prior->result_ref;
                }
                [$ref,$tenant,$meta] = $write($data);
                DB::table('platform_audit_events')->insert([
                    'tenant_id' => $tenant,
                    'actor_user_id' => $r->user()->id,
                    'action_code' => $action,
                    'resource_type' => str_starts_with($action, 'tenant.') ? 'tenant' : 'platform',
                    'resource_id' => (int) ($data['target_id'] ?? $tenant ?? 0),
                    'correlation_id' => $key,
                    'occurred_at' => now(),
                    'reason' => $data['reason'] ?? null,
                    'after_json' => json_encode($meta, JSON_THROW_ON_ERROR),
                ]);
                DB::table('platform_commands')->insert(['actor_user_id' => $r->user()->id, 'action_code' => $action, 'request_key' => $key, 'payload_hash' => $hash, 'result_ref' => (string) $ref, 'created_at' => now(), 'updated_at' => now()]);

                return (string) $ref;
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                abort(409, 'Concurrent or duplicate record. Reload before retrying.');
            }
            throw $e;
        }
    }

    public function tenantStatus(Request $r, string $id, array $data): string
    {
        return $this->command($r, 'tenant.manage', 'tenant.status', $data + ['target_id' => $id], function ($d) use ($id) {
            $tenant = DB::table('tenants')->where('id', $id)->lockForUpdate()->first();
            abort_unless($tenant, 404);
            abort_unless(in_array($tenant->status, ['active', 'suspended'], true), 409, 'Provisioning or closed tenants require a separate approved workflow.');
            abort_unless($tenant->status === $d['expected_status'], 409, 'Tenant state changed. Reload the details before trying again.');
            DB::table('tenants')->where('id', $id)->update(['status' => $d['status'], 'updated_at' => now()]);

            return [$id, $id, ['from' => $tenant->status, 'to' => $d['status']]];
        });
    }

    public function createPlan(Request $r, array $data): string
    {
        return $this->command($r, 'plan.manage', 'plan.create', $data, function ($d) {
            $last = DB::table('plans')->where('code', $d['code'])->orderByDesc('version')->lockForUpdate()->first();
            $version = $last ? (int) $last->version + 1 : 1;
            abort_if($version > 4294967295, 409);
            $id = DB::table('plans')->insertGetId([
                'code' => $d['code'], 'version' => $version, 'name' => $d['name'], 'monthly_price' => $d['monthly_price'], 'currency' => $d['currency'],
                'features' => json_encode($d['features'], JSON_THROW_ON_ERROR), 'limits_json' => json_encode($d['limits_json'], JSON_THROW_ON_ERROR), 'status' => 'active',
            ]);

            return [$id, null, ['plan_id' => (string) $id, 'code' => $d['code'], 'version' => $version]];
        });
    }

    public function retirePlan(Request $r, string $id, array $data): string
    {
        return $this->command($r, 'plan.manage', 'plan.retire', $data + ['target_id' => $id], function ($d) use ($id) {
            $plan = DB::table('plans')->where('id', $id)->lockForUpdate()->first();
            abort_unless($plan, 404);
            abort_unless($plan->status === 'active', 409);
            DB::table('plans')->where('id', $id)->update(['status' => 'retired', 'updated_at' => now()]);

            return [$id, null, ['plan_id' => $id, 'from' => $plan->status, 'to' => 'retired']];
        });
    }

    public function assignSubscription(Request $r, string $tenantId, array $data): string
    {
        return $this->command($r, 'subscription.manage', 'subscription.assign', $data + ['tenant_id' => $tenantId], function ($d) use ($tenantId) {
            $tenant = DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            abort_unless($tenant, 404);
            abort_unless($tenant->status === 'active', 409, 'Only active tenants may receive a subscription.');
            $plan = DB::table('plans')->where('id', $d['plan_id'])->lockForUpdate()->first();
            abort_unless($plan, 404);
            abort_unless($plan->status === 'active', 409, 'Select an active plan version.');
            $start = Carbon::createFromFormat('!Y-m-d\TH:i', $d['start_at'], 'UTC');
            $end = Carbon::createFromFormat('!Y-m-d\TH:i', $d['end_at'], 'UTC');
            if ($end->lte($start) || $end->lte(now()) || $start->lt(now()->startOfMinute()) || $end->gt($start->copy()->addYears(2))) {
                throw ValidationException::withMessages(['end_at' => 'Choose a current/future UTC start and an end within two years.']);
            }
            $overlap = DB::table('subscriptions')->where('tenant_id', $tenantId)->whereIn('status', ['trial', 'active'])->where('start_at', '<', $end)->where('end_at', '>', $start)->lockForUpdate()->first(['id']);
            abort_if($overlap !== null, 409, 'Subscription dates overlap an existing active or trial assignment.');
            $snapshot = ['plan_id' => (string) $plan->id, 'code' => $plan->code, 'version' => $plan->version, 'name' => $plan->name, 'monthly_price' => (string) $plan->monthly_price, 'currency' => $plan->currency, 'features' => json_decode($plan->features), 'limits_json' => json_decode($plan->limits_json)];
            $id = DB::table('subscriptions')->insertGetId(['tenant_id' => $tenantId, 'plan_id' => $plan->id, 'status' => $d['status'], 'start_at' => $start, 'end_at' => $end, 'external_ref' => $d['external_ref'] ?? null, 'entitlement_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);

            return [$id, $tenantId, ['subscription_id' => (string) $id, 'plan_id' => (string) $plan->id, 'status' => $d['status']]];
        });
    }

    public function suspendSubscription(Request $r, string $tenantId, string $id, array $data): string
    {
        return $this->command($r, 'subscription.manage', 'subscription.suspend', $data + ['tenant_id' => $tenantId, 'target_id' => $id], function ($d) use ($tenantId, $id) {
            abort_unless(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(), 404);
            $sub = DB::table('subscriptions')->where('tenant_id', $tenantId)->where('id', $id)->lockForUpdate()->first();
            abort_unless($sub, 404);
            abort_unless(in_array($sub->status, ['active', 'trial'], true) && Carbon::parse($sub->end_at)->isFuture(), 409, 'Only current or future assignments can be suspended.');
            DB::table('subscriptions')->where('tenant_id', $tenantId)->where('id', $id)->update(['status' => 'suspended', 'updated_at' => now()]);

            return [$id, $tenantId, ['subscription_id' => $id, 'from' => $sub->status, 'to' => 'suspended']];
        });
    }
}
