@extends ('layouts.manufacturer')
@section ('title','Job revision details')
@section ('description','Historical revision snapshot and commercial terms.')
@section ('content')
    <a href="{{ route('jobs.show',[$workspace->slug,$job->id]) }}"
        >Back to job JW-{{ $job->id }}</a
    >
    <section class="panel">
        <h2>Revision {{ $rev->revision_no }} · {{ $rev->status }}</h2>
        <p>Dispatch: {{ $rev->planned_dispatch }} · Due: {{ $rev->due_date }}</p>
        <p>{{ $rev->notes }}</p>
        <p>{{ $rev->reason }}</p>
        @include ('jobs.lines')
    </section>
@endsection
