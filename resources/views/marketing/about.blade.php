@extends ('layouts.marketing')
@section ('title', 'About | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Our product direction</div>
            <h1>A focused alternative to another full ERP.</h1>
            <p>JobWork360 is a proposed industrial subcontractor coordination platform for Indian manufacturing MSMEs.</p>
        </div>
    </section>
    <section class="section container">
        <div class="feature-grid">
            <article class="feature-card">
                <h2>Our vision</h2>
                <p>Give manufacturers a clear view of materials, job commitments and quality outcomes outside their factories.</p>
            </article>
            <article class="feature-card">
                <h2>Our approach</h2>
                <p>Work alongside existing accounting tools. Prioritise mobile usability, controlled transactions and shared vendor workflows.</p>
            </article>
            <article class="feature-card">
                <h2>Current stage</h2>
                <p>Requirements and architecture drafts are prepared. Customer validation and implementation remain pending.</p>
            </article>
        </div>
        <div class="notice">
            No customers, partnerships or operating metrics are claimed. The
            website is a development preview.
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
