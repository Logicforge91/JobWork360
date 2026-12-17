@extends ('layouts.marketing')
@section ('title', 'FAQ | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Questions & answers</div>
            <h1>Get to know JobWork360.</h1>
            <p>Learn what the proposed platform does and what is still under development.</p>
        </div>
    </section>
    <section class="section narrow container">
        <div class="faq-list">
            @foreach ($faqs as $faq)
                <details>
                    <summary>{{ $faq['question'] }}</summary>
                    <p>{{ $faq['answer'] }}</p>
                </details>
            @endforeach
            <details>
                <summary>Can I purchase a plan now?</summary>
                <p>No. The <a class="text-link" href="{{ route('pricing') }}">pricing page</a> shows proposed prices for research only.</p>
            </details>
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
