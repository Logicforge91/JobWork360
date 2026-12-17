@extends ('layouts.platform')
@section ('title','Plan detail')
@section ('heading') {{ $plan->name }}· v{{ $plan->version }}@endsection
@section ('description','Immutable plan values and lifecycle status.')
@section ('actions')
    <a class="button subtle" href="{{ route('platform.plans.index') }}"
        >← Plans</a
    >
@endsection
@section ('content')
    <div class="dashboard-grid">
        <section class="panel">
            <h2>Plan information</h2>
            <dl class="facts">
                <dt>Code</dt>
                <dd>{{ $plan->code }}</dd>
                <dt>Version</dt>
                <dd>{{ $plan->version }}</dd>
                <dt>Price</dt>
                <dd>
                    {{ $plan->currency }} {{ $plan->monthly_price }} / month
                </dd>
                <dt>Status</dt>
                <dd>{{ $plan->status }}</dd>
            </dl>
        </section>
        <section class="panel">
            <h2>Version lifecycle</h2>
            <p>Retire a plan to stop new assignments. Existing subscriptions keep their original entitlement snapshot.</p>
            @if ($plan->status==='active'&&app(\App\Modules\Tenancy\Application\Services\PlatformAccess::class)->grants(auth()->id())->contains('plan.manage'))
                <form
                    method="post"
                    action="{{ route('platform.plans.retire',$plan->id) }}"
                    class="stack"
                    data-confirm="Retire this version?"
                >
                    @csrf
                    @include ('platform.partials.reason')
                    <button class="button danger" type="submit">
                        Retire plan
                    </button>
                </form>
            @endif
        </section>
        <section class="panel">
            <h2>Features</h2>
            <pre
                >{{ json_encode((object)$plan->features,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre
            >
        </section>
        <section class="panel">
            <h2>Limits</h2>
            <pre
                >{{ json_encode((object)$plan->limits_json,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre
            >
        </section>
    </div>
@endsection
