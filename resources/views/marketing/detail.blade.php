@extends ('layouts.marketing')
@section ('title', $item['title'].' | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <a class="text-link" href="{{ route($back) }}"
                >← Back to {{ $back }}</a
            >
            <div class="eyebrow detail-label">
                {{ $kind }} overview · Planned scope
            </div>
            <h1>{{ $item['title'] }}</h1>
            <p>{{ $item['description'] }}</p>
            <div class="actions">
                <a class="button button-primary" href="{{ route('demo') }}"
                    >Discuss a pilot →</a
                ><a class="button button-outline" href="{{ route('workflow') }}"
                    >View workflow</a
                >
            </div>
        </div>
    </section>
    <section class="section detail-grid container">
        <div>
            <h2>What the product is designed to support</h2>
            <ul class="check-list">
                @foreach ($item['details'] ?? $item['processes'] as $entry)
                    <li>{{ $entry }}</li>
                @endforeach
            </ul>
        </div>
        <aside class="feature-card">
            <div class="eyebrow">Illustrative business value</div>
            <h2>Operational visibility</h2>
            <p>{{ $item['outcome'] ?? $item['example'] }}</p>
            <p class="fine-print">Subject to implementation and pilot validation.</p>
        </aside>
    </section>
    @include ('partials.marketing-cta')
@endsection
