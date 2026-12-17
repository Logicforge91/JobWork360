@extends ('layouts.marketing')
@section ('title', 'Industries | JobWork360')
@section ('content')
    <section class="page-hero industry-hero">
        <div class="container">
            <div class="eyebrow"><span class="status-dot"></span> Industry solutions</div>
            <h1>Job-work control for the way your industry actually operates.</h1>
            <p>Every manufacturing segment has different materials, processes and quality gates. JobWork360 gives each team a focused workflow without losing the shared operational picture.</p>
            <div class="actions"><a class="button button-primary" href="{{ route('demo') }}">Discuss your workflow <span aria-hidden="true">&rarr;</span></a><a class="button button-outline" href="#industry-solutions">Explore industries</a></div>
        </div>
    </section>
    <div class="value-strip"><div class="container strip-inner"><span>Material traceability</span><span>Vendor accountability</span><span>Quality at every handoff</span></div></div>
    <section class="section container">
        <div id="industry-solutions" class="section-heading"><div class="eyebrow">Solutions by segment</div><h2>A practical starting point for every production network.</h2><p>Choose the closest fit to see the jobs, handoffs and controls JobWork360 is designed to support.</p></div>
        <div class="feature-grid two-col">
            @foreach ($items as $slug => $item)
                <article class="feature-card">
                    <span class="feature-icon">{{ str_pad((string) ($loop->iteration), 2, '0', STR_PAD_LEFT) }}</span>
                    <h2>{{ $item['title'] }}</h2>
                    <p>{{ $item['description'] }}</p>
                    <div class="tag-row">
                        @foreach ($item['processes'] as $process)
                            <span>{{ $process }}</span>
                        @endforeach
                    </div>
                    <a
                        class="text-link card-link"
                        href="{{ route('industries.show', $slug) }}"
                        >Explore solution →</a
                    >
                </article>
            @endforeach
        </div>
    </section>
    <section class="section workflow-section">
        <div class="container detail-grid">
            <div class="section-heading"><div class="eyebrow">Across every industry</div><h2>One operating rhythm. Your terminology.</h2><p>Standardize planning, dispatch, processing, inspection and reconciliation while keeping each segment’s process language visible to the people doing the work.</p></div>
            <div class="industry-proof"><div><strong>01</strong><span>Plan the job with clear quantities and dates</span></div><div><strong>02</strong><span>Follow material through every vendor handoff</span></div><div><strong>03</strong><span>Verify returns, quality and commercial closure</span></div></div>
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
