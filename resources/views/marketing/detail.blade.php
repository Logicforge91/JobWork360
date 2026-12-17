@extends ('layouts.marketing')
@section ('title', $item['title'].' | JobWork360')
@section ('content')
    <section class="page-hero industry-hero">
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
    <section class="section detail-grid container industry-detail">
        <div>
            <h2>What the product is designed to support</h2>
            <ul class="check-list">
                @foreach ($item['details'] ?? $item['processes'] as $entry)
                    <li>{{ $entry }}</li>
                @endforeach
            </ul>
        </div>
        <aside class="feature-card industry-outcome">
            <div class="eyebrow">Operational value</div>
            <h2>Operational visibility</h2>
            <p>{{ $item['outcome'] ?? $item['example'] }}</p>
            <p class="fine-print">Subject to implementation and pilot validation.</p>
        </aside>
    </section>
    <section class="section workflow-section">
        <div class="container">
            <div class="section-heading"><div class="eyebrow">Designed around the work</div><h2>Make each handoff easier to trust.</h2><p>Use a shared record for the material, process, evidence and decision at every stage.</p></div>
            <div class="feature-grid industry-detail-grid">
                @foreach (($item['processes'] ?? []) as $index => $process)
                    <article class="feature-card"><span class="feature-icon">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span><h3>{{ $process }}</h3><p>Capture the job context, owner, status and evidence needed to move this stage forward.</p></article>
                @endforeach
            </div>
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
