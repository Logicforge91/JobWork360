@extends ('layouts.marketing')
@section ('title', 'Pricing | JobWork360')
@section ('content')
    <section class="page-hero pricing-hero">
        <div class="container">
            <div class="eyebrow"><span class="status-dot"></span> Proposed subscription model</div>
            <h1>Simple plans for growing teams.</h1>
            <p>Choose the level of control that matches your operation—from a single workshop to a multi-site manufacturing network.</p>
            <div class="pricing-toggle" role="group" aria-label="Billing period"><button type="button" class="is-active" data-period="monthly">Monthly</button><button type="button" data-period="yearly">Yearly <span>Save 2 months</span></button></div>
        </div>
    </section>
    <section class="section container">
        <div class="feature-grid pricing-grid">
            @foreach ($plans as $slug => $plan)
                <article class="feature-card plan-card {{ $slug === 'professional' ? 'is-recommended' : '' }}">
                    @if ($slug === 'professional') <span class="plan-badge">Recommended</span> @endif
                    <h2>{{ $plan['name'] }}</h2>
                    <p>{{ $plan['summary'] }}</p>
                    <div class="price">
                        <span class="price-value" data-monthly="{{ $plan['price'] }}" data-yearly="{{ number_format((float) str_replace(',', '', $plan['price']) * 10, 0, '.', ',') }}">{{ $plan['currency'] }} {{ $plan['price'] }}</span><small class="price-period">/month</small>
                    </div>
                    <ul class="check-list">
                        @foreach ($plan['items'] as $entry)
                            <li>{{ $entry }}</li>
                        @endforeach
                    </ul>
                    <a
                        class="button button-primary"
                        href="{{ route('demo', ['plan'=>$slug]) }}"
                        >Discuss {{ $plan['name'] }}</a
                    >
                </article>
            @endforeach
        </div>
        @php($comparison = collect($plans)->flatMap(fn ($plan) => $plan['items'])->unique()->values())
        <div class="pricing-comparison">
            <div class="section-heading"><div class="eyebrow">Compare plans</div><h2>Find the right operating fit.</h2><p>See the proposed coverage included in each plan.</p></div>
            <div class="table-wrap"><table><thead><tr><th>Capability</th>@foreach ($plans as $plan)<th>{{ $plan['name'] }}</th>@endforeach</tr></thead><tbody>@foreach ($comparison as $capability)<tr><td>{{ $capability }}</td>@foreach ($plans as $plan)<td>{!! in_array($capability, $plan['items'], true) ? '<span class="comparison-check" aria-label="Included">&#10003;</span>' : '<span class="comparison-dash" aria-label="Not included">&mdash;</span>' !!}</td>@endforeach</tr>@endforeach</tbody></table></div>
        </div>
        <p class="notice">No payment or signup is collected. Final features, limits, taxes and prices require stakeholder approval.</p>
    </section>
    @include ('partials.marketing-cta')
@endsection
@push('scripts')
<script>
document.querySelectorAll('[data-period]').forEach(function (button) {
    button.addEventListener('click', function () {
        document.querySelectorAll('[data-period]').forEach(function (item) { item.classList.toggle('is-active', item === button); });
        var yearly = button.dataset.period === 'yearly';
        document.querySelectorAll('.price-value').forEach(function (price) { price.textContent = 'INR ' + price.dataset[yearly ? 'yearly' : 'monthly']; });
        document.querySelectorAll('.price-period').forEach(function (period) { period.textContent = yearly ? '/year' : '/month'; });
    });
});
</script>
@endpush
