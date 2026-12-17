<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\PlatformActionRequest;
use App\Http\Requests\PlatformPlanRequest;
use App\Http\Requests\PlatformReasonRequest;
use App\Http\Requests\PlatformSubscriptionRequest;
use App\Modules\Tenancy\Application\Services\PlatformAccess;
use App\Modules\Tenancy\Application\Services\PlatformAdministration;
use App\Modules\Tenancy\Infrastructure\Repositories\PlatformReadRepository;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PlatformController
{
    public function __construct(private PlatformReadRepository $read, private PlatformAdministration $write) {}

    public function dashboard()
    {
        return view('platform.dashboard', $this->read->metrics());
    }

    public function tenants(Request $r)
    {
        $data = $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:'.implode(',', array_keys(config('reference.platform.tenant_statuses')))]);

        return view('platform.tenants', ['tenants' => $this->read->tenants($data['q'] ?? '', $data['status'] ?? '')]);
    }

    public function tenant(string $id)
    {
        return view('platform.tenant', ['tenant' => $this->read->tenant($id), 'subscriptions' => $this->read->subscriptions($id), 'plans' => $this->read->availablePlans()]);
    }

    public function tenantStatus(PlatformActionRequest $r, string $id)
    {
        $this->write->tenantStatus($r, $id, $r->validated());

        return redirect()->route('platform.tenants.show', $id)->with('status', 'Tenant status recorded.');
    }

    public function plans()
    {
        return view('platform.plans', ['plans' => $this->read->plans()]);
    }

    public function createPlan()
    {
        return view('platform.plan-create');
    }

    public function storePlan(PlatformPlanRequest $r)
    {
        $id = $this->write->createPlan($r, $r->payload());

        return redirect()->route('platform.plans.show', $id)->with('status', 'New plan version recorded.');
    }

    public function plan(string $id)
    {
        return view('platform.plan', ['plan' => $this->read->plan($id)]);
    }

    public function retirePlan(PlatformReasonRequest $r, string $id)
    {
        $this->write->retirePlan($r, $id, $r->validated());

        return redirect()->route('platform.plans.show', $id)->with('status', 'Plan version retired. Existing history remains.');
    }

    public function subscriptions()
    {
        return view('platform.subscriptions', ['subscriptions' => $this->read->subscriptions()]);
    }

    public function assignSubscription(PlatformSubscriptionRequest $r, string $id)
    {
        try {
            $this->write->assignSubscription($r, $id, $r->validated());
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }

            return redirect()->route('platform.tenants.show', $id)
                ->withInput()
                ->withErrors(['subscription' => $e->getMessage() ?: 'The subscription conflicts with the current tenant state.']);
        }

        return redirect()->route('platform.tenants.show', $id)->with('status', 'Subscription assignment recorded. No payment collected.');
    }

    public function suspendSubscription(PlatformReasonRequest $r, string $id, string $subscription)
    {
        $this->write->suspendSubscription($r, $id, $subscription, $r->validated());

        return redirect()->route('platform.tenants.show', $id)->with('status', 'Subscription suspended.');
    }

    public function reports()
    {
        return view('platform.reports', $this->read->metrics());
    }

    public function audit()
    {
        return view('platform.audit', ['events' => $this->read->audit()]);
    }

    public function settings(Request $r, PlatformAccess $access)
    {
        return view('platform.settings', ['grants' => $access->grants($r->user()->id)]);
    }
}
