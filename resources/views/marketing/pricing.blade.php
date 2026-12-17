@extends ('layouts.marketing')
@section ('title', 'Pricing | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Proposed subscription model</div>
            <h1>Simple plans for growing teams.</h1>
            <p>These are indicative monthly prices for customer research, excluding applicable taxes. Plans are not available to purchase.</p>
        </div>
    </section>
    <section class="section container">
        <div class="feature-grid">
            @foreach ($plans as $slug => $plan)
                <article class="feature-card plan-card">
                    <h2>{{ $plan['name'] }}</h2>
                    <p>{{ $plan['summary'] }}</p>
                    <div class="price">
                        {{ $plan['currency_symbol'] ?? $plan['currency'] ?? '' }}{{ $plan['price'] }}<small>/month</small>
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
        <p class="notice">No payment or signup is collected. Final features, limits, taxes and prices require stakeholder approval.</p>
    </section>
    @include ('partials.marketing-cta')
@endsection
