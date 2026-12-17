@extends ('layouts.marketing')
@section ('title', 'Page not found | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">404</div>
            <h1>Page not found.</h1>
            <p>The requested page may have moved or may not exist.</p>
            <div class="actions">
                <a class="button button-primary" href="{{ route('home') }}"
                    >Return home</a
                >
            </div>
        </div>
    </section>
@endsection
