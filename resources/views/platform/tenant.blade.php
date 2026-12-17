@extends ('layouts.platform')
@section ('title','Tenant details')
@section ('heading') {{ $tenant->legal_name }}@endsection
@section ('description','Workspace registry and subscription history. All changes are audited.')
@section ('actions')
    <a class="button subtle" href="{{ route('platform.tenants.index') }}"
        >← Tenants</a
    >
@endsection
@section ('content')
    @php
        $grants = app(\App\Modules\Tenancy\Application\Services\PlatformAccess::class)->grants(auth()->id());
    @endphp
    <div class="dashboard-grid">
        <section class="panel">
            <h2>Company details</h2>
            <dl class="facts">
                <dt>Tenant ID</dt>
                <dd>{{ $tenant->id }}</dd>
                <dt>Slug</dt>
                <dd>{{ $tenant->slug }}</dd>
                <dt>Timezone</dt>
                <dd>{{ $tenant->timezone }}</dd>
                <dt>Status</dt>
                <dd>
                    <span
                        class="status"
                        data-status="{{ $tenant->status }}"
                        >{{ $tenant->status }}</span
                    >
                </dd>
                <dt>Created (UTC)</dt>
                <dd>{{ $tenant->created_at }}</dd>
            </dl>
        </section>
        <section class="panel">
            <h2>Workspace access</h2>
            <p class="muted">Suspension blocks manufacturer workspace selection. It does not delete company data or alter historical subscriptions.</p>
            @if ($grants->contains('tenant.manage')&&in_array($tenant->status,config('reference.platform.tenant_access_statuses'),true))
                <form
                    class="stack"
                    method="post"
                    action="{{ route('platform.tenants.status',$tenant->id) }}"
                    data-confirm="Change this workspace's access status?"
                >
                    @csrf
                    <input
                        type="hidden"
                        name="expected_status"
                        value="{{ $tenant->status }}"
                    /><input
                        type="hidden"
                        name="status"
                        value="{{ $tenant->status==='active'?'suspended':'active' }}"
                    />
                    @include ('platform.partials.reason')
                    <button
                        class="button {{ $tenant->status==='active'?'danger':'primary' }}"
                        type="submit"
                    >
                        {{ $tenant->status==='active'?'Suspend workspace':'Reactivate workspace' }}
                    </button>
                </form>
            @else
                <p class="muted">No status change available for your role or current state.</p>
            @endif
        </section>
    </div>
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Subscription history</h2>
                <p>Entitlement records, not billing transactions.</p>
            </div>
        </div>
        @include ('platform.partials.subscription-table')
    </section>
    @if ($grants->contains('subscription.manage')&&$tenant->status==='active')
        @php
            $futureSubscription = $subscriptions->getCollection()
                ->whereIn('status', ['active', 'trial'])
                ->filter(fn ($subscription) => $subscription->end_at->isFuture())
                ->sortByDesc('end_at')
                ->first();
            $defaultStart = $futureSubscription?->end_at?->copy()->addMinute() ?? now()->addMinutes(5);
            $defaultEnd = $defaultStart->copy()->addDays(30);
        @endphp
        <section class="panel">
            <h2>Assign plan version</h2>
            <p class="muted">No overlapping active or trial date ranges. Use UTC. Plan contents are snapshotted; no payment is collected.</p>
            @if ($plans->isEmpty())
                <p>No active plans. <a href="{{ route('platform.plans.index') }}">View plan catalogue</a>.</p>
            @else
                <form
                    method="post"
                    action="{{ route('platform.subscriptions.assign',$tenant->id) }}"
                    class="stack"
                    data-confirm="Record this subscription assignment?"
                >
                    @csrf
                    <div class="form-grid">
                        <label
                            >Plan version<select name="plan_id" required>
                                <option value="">Select a plan</option>
                                @foreach ($plans as $plan)
                                    <option
                                        value="{{ $plan->id }}"
                                        @selected ((string)old('plan_id')===(string)$plan->id)
                                    >
                                        {{ $plan->name }} ({{ $plan->code }} v{{ $plan->version }})
                                    </option>
                                @endforeach</select></label
                        ><label
                            >Status<select name="status">
                                @foreach (config('reference.platform.subscription_statuses') as $status => $label)
                                    <option value="{{ $status }}" @selected (old('status', 'trial') === $status)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select></label
                        ><label
                            >Start UTC<input
                                name="start_at"
                                type="datetime-local"
                                required
                                min="{{ now()->format('Y-m-d\TH:i') }}"
                                value="{{ old('start_at',$defaultStart->format('Y-m-d\TH:i')) }}" /></label
                        ><label
                            >End UTC<input
                                name="end_at"
                                type="datetime-local"
                                required
                                min="{{ now()->addMinute()->format('Y-m-d\TH:i') }}"
                                value="{{ old('end_at',$defaultEnd->format('Y-m-d\TH:i')) }}" /></label
                        ><label
                            >External reference (optional)<input
                                name="external_ref"
                                maxlength="120"
                                value="{{ old('external_ref') }}"
                        /></label>
                    </div>
                    @include ('platform.partials.reason')
                    <button type="submit" class="button primary">
                        Assign subscription
                    </button>
                </form>
            @endif
        </section>
    @endif
@endsection
