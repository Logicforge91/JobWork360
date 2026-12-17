@extends ('layouts.manufacturer')
@section ('title','Operations overview')
@section ('description','Your manufacturing workspace, site coverage and permitted operational records.')
@section ('content')
    <section class="mfg-hero">
        <div>
            <p class="eyebrow">MANUFACTURER CONTROL CENTRE</p>
            <h2>Make every movement accountable.</h2>
            <p>Review the organisation setup and authorised records. Manufacturing transaction entry is not enabled in this release.</p>
        </div>
        <a
            class="button subtle"
            href="{{ route('manufacturer.sites',$workspace->slug) }}"
            >View sites</a
        >
    </section>
    <form
        class="filters panel"
        method="get"
        action="{{ route('manufacturer.dashboard',$workspace->slug) }}"
    >
        <label
            >Site scope<select name="site">
                <option value="">All assigned sites</option>
                @foreach ($sites as $s)
                    <option
                        value="{{ $s->id }}"
                        @selected ((string)$s->id===$site)
                    >
                        {{ $s->name }} ({{ $s->code }})
                    </option>
                @endforeach</select></label
        ><button class="button primary" type="submit">Apply filter</button>
    </form>
    <div class="jw-bento mfg-metrics" aria-label="Manufacturing metrics">
        @foreach ($metrics as $label=>$value)
            <div class="metric jw-card jw-span-3">
                <span class="jw-card__label">{{ $label }}</span
                ><strong class="jw-card__value">{{ number_format($value) }}</strong
                ><small>Current site scope</small>
            </div>
        @endforeach
    </div>
    <div class="mfg-grid">
        <section class="panel">
            <h2>Job status distribution</h2>
            @if (!$grants->contains('tenant.rpt-01.getDashboard') || !$grants->contains('tenant.job-01.listJobs'))
                <p class="muted">Job metrics require dashboard and job-list permissions.</p>
            @else
                @forelse ($statuses as $row)
                    <div class="mfg-chart-row">
                        <span>{{ $row->status }}</span
                        ><progress
                            max="{{ max(1,$statuses->sum('total')) }}"
                            value="{{ $row->total }}"
                        >
                            {{ $row->total }}</progress
                        ><strong>{{ $row->total }}</strong>
                    </div>
                @empty
                    <p class="muted">No job records in the selected sites.</p>
                @endforelse
            @endif
        </section>
        <section class="panel">
            <h2>My recent organisation changes</h2>
            @forelse ($recent as $entry)
                <div class="mfg-activity">
                    <strong>{{ $entry->action_code }}</strong
                    ><small>{{ $entry->occurred_at }} UTC</small>
                </div>
            @empty
                <p class="muted">No visible changes yet.</p>
            @endforelse
        </section>
    </div>
    <section class="panel">
        <h2>Workspace setup</h2>
        <div class="mfg-grid">
            @foreach ([['sites','Sites','Review assigned facilities.'],['warehouses','Warehouses','Review storage facilities.'],['settings','Settings','View account and workspace configuration.']] as [$link,$label,$desc])
                <a
                    class="mfg-tile"
                    href="{{ route('manufacturer.'.$link,$workspace->slug) }}"
                    ><strong>{{ $label }}</strong><span>{{ $desc }}</span></a
                >
            @endforeach
            @if ($owner)
                <a
                    class="mfg-tile"
                    href="{{ route('manufacturer.company',$workspace->slug) }}"
                    ><strong>Company profile</strong
                    ><span
                        >Maintain legal entities and GST identifiers.</span
                    ></a
                >
            @endif
        </div>
    </section>
    <section class="panel">
        <h2>Planned operational modules</h2>
        <p class="muted">Vendor portal, material inventory, job work, dispatch, receipts, quality, reconciliation and finance are not yet available. No placeholder links or sample production figures are shown.</p>
    </section>
@endsection
