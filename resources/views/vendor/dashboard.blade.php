@extends ('layouts.vendor')
@section ('title','Vendor operations overview')
@section ('description','Review published jobs and incoming materials shared by your manufacturer.')
@section ('content')
    <section class="vendor-hero">
        <p class="eyebrow">VENDOR CONTROL CENTRE</p>
        <h2>Work together. Track every delivery.</h2>
        <p>Only records assigned to {{ $workspace->display_name }} are visible in this workspace.</p>
        <a class="button" href="{{ route('vendor.jobs',$scope) }}"
            >View assigned jobs</a
        >
        <a class="button subtle" href="{{ route('vendor.dispatches',$scope) }}"
            >Incoming material</a
        >
    </section>
    <div class="jw-bento" aria-label="Vendor metrics">
        @foreach ($metrics as $name=>$value)
            <article class="metric jw-card jw-span-3">
                <span class="jw-card__label">{{ $name }}</span><strong class="jw-card__value">{{ $value }}</strong
                ><small>Authorised vendor records</small>
            </article>
        @endforeach
    </div>
    <section class="panel">
        <h2>Receipt reporting workflow</h2>
        <ol class="vendor-steps">
            <li>Manufacturer posts a dispatch</li>
            <li>Review the allocated material and unit</li>
            <li>Submit actual quantity and discrepancy reason</li>
            <li>
                Manufacturer reviews the report in a future stock-posting
                workflow
            </li>
        </ol>
        <p class="muted">Job creation, decisions, progress updates and final inventory reconciliation are not implemented in this release.</p>
    </section>
@endsection
