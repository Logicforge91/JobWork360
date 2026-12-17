@extends ('layouts.marketing')
@section ('title', 'Industries | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Industry solutions</div>
            <h1>Built around real manufacturing workflows.</h1>
            <p>Initial customer discovery focuses on CNC and industrial component businesses in India.</p>
        </div>
    </section>
    <section class="section container">
        <div class="feature-grid two-col">
            @foreach ($items as $slug => $item)
                <article class="feature-card">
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
    @include ('partials.marketing-cta')
@endsection
