@extends ('layouts.marketing')
@section ('title', 'Workflow | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">End-to-end workflow</div>
            <h1>From job order to verified settlement.</h1>
            <p>Review the job-work lifecycle and connect a workspace to see live operational records.</p>
        </div>
    </section>
    <section class="section container">
        <div class="workflow-grid">
            @foreach ($steps as $step)
                <article class="feature-card">
                    <h2>{{ $step['title'] }}</h2>
                    <p>{{ $step['description'] }}</p>
                </article>
            @endforeach
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
