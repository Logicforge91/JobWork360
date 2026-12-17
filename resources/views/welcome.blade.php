@extends ('layouts.marketing')

@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="hero-content">
                <p class="eyebrow">Industrial Subcontractor Management</p>
                <h1>JobWork360</h1>
                <p class="lead">Material traceability, quality, and reconciliation for manufacturing job-work.</p>
                <div
                    class="hero-actions d-flex flex-column flex-md-row align-items-center justify-content-center justify-content-md-start mt-4 gap-3"
                >
                    <a href="{{ route('demo') }}" class="button button-primary"
                        >Request a demo <span aria-hidden="true">→</span></a
                    >
                    <a
                        href="{{ route('features') }}"
                        class="button button-outline"
                        >Explore features</a
                    >
                </div>
            </div>
        </div>
    </section>

    @include ('partials.marketing-cta')
@endsection
