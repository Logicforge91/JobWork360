<?php

namespace App\Modules\Tenancy\Infrastructure\Repositories;

use App\Modules\Tenancy\Infrastructure\Models\PlatformAuditEvent;
use App\Modules\Tenancy\Infrastructure\Models\PlatformPlan;
use App\Modules\Tenancy\Infrastructure\Models\PlatformSubscription;
use App\Modules\Tenancy\Infrastructure\Models\PlatformTenant;
use Illuminate\Support\Facades\DB;

final class PlatformReadRepository
{
    public function tenants(string $search, string $status)
    {
        return PlatformTenant::query()->select('id', 'slug', 'legal_name', 'timezone', 'status', 'created_at')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('legal_name', 'like', '%'.$search.'%')->orWhere('slug', 'like', '%'.$search.'%')))
            ->when($status !== '', fn ($q) => $q->where('status', $status))->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function tenant(string $id)
    {
        return PlatformTenant::query()->findOrFail($id);
    }

    public function plans()
    {
        return PlatformPlan::query()->orderBy('code')->orderByDesc('version')->paginate(20);
    }

    public function plan(string $id)
    {
        return PlatformPlan::query()->findOrFail($id);
    }

    public function availablePlans()
    {
        return PlatformPlan::query()->where('status', 'active')->orderBy('code')->orderByDesc('version')->get(['id', 'code', 'version', 'name']);
    }

    public function subscriptions(?string $tenantId = null)
    {
        return PlatformSubscription::query()->join('tenants as t', 't.id', '=', 'subscriptions.tenant_id')->join('plans as p', 'p.code', '=', 'subscriptions.plan_id')
            ->select('subscriptions.*', 't.legal_name as tenant_name', 'p.name as plan_name', 'p.version as plan_version')
            ->when($tenantId !== null, fn ($q) => $q->where('subscriptions.tenant_id', $tenantId))->orderByDesc('subscriptions.id')->paginate(20);
    }

    public function audit()
    {
        return PlatformAuditEvent::query()->orderByDesc('id')->paginate(30);
    }

    public function metrics(): array
    {
        $now = now();
        $effective = DB::table('subscriptions as s')->join('tenants as t', 't.id', '=', 's.tenant_id')->where('t.status', 'active')->whereIn('s.status', ['active', 'trial'])->where('s.start_at', '<=', $now)->where('s.end_at', '>', $now);
        $active = (clone $effective)->where('s.status', 'active');

        return [
            'tenants' => DB::table('tenants')->count(),
            'activeTenants' => DB::table('tenants')->where('status', 'active')->count(),
            'suspendedTenants' => DB::table('tenants')->where('status', 'suspended')->count(),
            'activePlans' => DB::table('plans')->where('status', 'active')->count(),
            'activeSubscriptions' => (clone $active)->distinct()->count('s.tenant_id'),
            'trialSubscriptions' => (clone $effective)->where('s.status', 'trial')->distinct()->count('s.tenant_id'),
            'expiring' => (clone $effective)->where('s.end_at', '<=', $now->copy()->addDays(30))->count(),
            // Use exact DECIMAL arithmetic and group by currency. Not collected revenue.
            'nominalMonthly' => (clone $active)->join('plans as p', 'p.code', '=', 's.plan_id')->selectRaw('p.currency, SUM(p.monthly_price) as amount')->groupBy('p.currency')->get(),
            'recentTenants' => DB::table('tenants')->select('id', 'slug', 'legal_name', 'status', 'created_at')->orderByDesc('id')->limit(6)->get(),
        ];
    }
}
