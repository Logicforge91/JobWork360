@extends ('layouts.team')
@section ('title','Workspace access centre')
@section ('description','Manage authorised employees and see your effective access.')
@section ('content')
    <div class="metric-grid">
        <div class="metric">
            <span>Active site grants</span><strong>{{ $sites->count() }}</strong
            ><small>Current membership</small>
        </div>
        <div class="metric">
            <span>Effective permission codes</span
            ><strong>{{ $grants->count() }}</strong
            ><small>Includes planned grants</small>
        </div>
        <div class="metric">
            <span>Team administration</span
            ><strong class="team-small">{{ $owner?'Owner':'Member' }}</strong
            ><small>Separate from platform roles</small>
        </div>
    </div>
    <section class="panel">
        <h2>Authorised sites</h2>
        @forelse ($sites as $site)
            <p>{{ $site->name }} · {{ $site->code }}</p>
        @empty
            <p>No active site grants.</p>
        @endforelse
    </section>
    <section class="panel">
        <h2>Planned operational access</h2>
        <p class="muted">Only available routes are shown in the sidebar. These permission groups describe future modules, not implemented endpoints.</p>
        <div class="team-grid">
            @foreach ($groups as $module=>$codes)
                @php ($count=$grants->intersect(array_keys($codes))->count())
                <div class="team-tile">
                    <strong
                        >{{ ['MAS'=>'Masters','JOB'=>'Job orders','DSP'=>'Dispatch','RCV'=>'Receipts','QC'=>'Quality','REC'=>'Reconciliation','FIN'=>'Finance','RPT'=>'Reporting','CMP'=>'Compliance'][$module]??$module }}</strong
                    ><span>{{ $count }} / {{ count($codes) }} grants</span>
                </div>
            @endforeach
        </div>
    </section>
    <section class="panel">
        <details>
            <summary>Effective permission codes (read only)</summary>
            <ul class="grant-list">
                @foreach ($grants->sort() as $code)
                    <li>{{ $code }}</li>
                @endforeach
            </ul>
        </details>
    </section>
@endsection
