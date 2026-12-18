@extends ('layouts.marketing')
@section ('title', 'Features | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Product capabilities</div>
            <h1>Control every outsourced operation.</h1>
            <p>Six connected capabilities planned for the core manufacturing workflow. Explore each module below.</p>
        </div>
    </section>
    <section class="section container">
        <div class="feature-grid">
            @foreach ($items as $slug => $item)
                <article class="feature-card">
                    <span class="feature-icon" aria-hidden="true">{{ $item['icon'] }}</span>
                    <h2>{{ $item['title'] }}</h2>
                    <p>{{ $item['description'] }}</p>
                    <a
                        class="text-link card-link"
                        href="{{ route('features.show', $slug) }}"
                        >Explore feature →</a
                    >
                </article>
            @endforeach
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
