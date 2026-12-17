@extends ('layouts.platform')
@section ('title','Overview')
@section ('heading','Platform overview')
@section ('description','Monitor workspace registrations, plan versions and subscription assignments.')
@section ('actions')
    <a class="button primary" href="{{ route('platform.tenants.index') }}"
        >Manage tenants →</a
    >
@endsection
@section ('content')
    @include ('platform.partials.metrics')
    <div class="dashboard-grid">
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Workspace status</h2>
                    <p>Current tenant registry</p>
                </div>
            </div>
            <div class="breakdown">
                @foreach ([['Active',$activeTenants],['Suspended',$suspendedTenants],['Other',max(0,$tenants-$activeTenants-$suspendedTenants)]] as [$label,$count])
                    <div class="breakdown-row">
                        <span>{{ $label }}</span
                        ><meter
                            min="0"
                            max="{{ max(1,$tenants) }}"
                            value="{{ $count }}"
                        >
                            {{ $count }}</meter
                        ><strong>{{ $count }}</strong>
                    </div>
                @endforeach
            </div>
        </section>
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Nominal monthly plan value</h2>
                    <p>Active, effective assignments on active tenants.</p>
                </div>
            </div>
            @forelse ($nominalMonthly as $row)
                <div class="money">{{ $row->currency }} {{ $row->amount }}</div>
            @empty
                <p class="money">INR 0.0000</p>
            @endforelse
            <p class="muted">Sum of recorded plan prices, not money received or a profit forecast. {{ $activePlans }} active plan versions.</p>
            <a href="{{ route('platform.reports') }}">View reports →</a>
        </section>
    </div>
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Recent workspaces</h2>
                <p>Latest registered companies</p>
            </div>
            <a href="{{ route('platform.tenants.index') }}">All tenants →</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Company</th>
                        <th>Slug</th>
                        <th>Status</th>
                        <th>Created (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentTenants as $row)
                        <tr>
                            <td>
                                <a
                                    href="{{ route('platform.tenants.show',$row->id) }}"
                                    >{{ $row->legal_name }}</a
                                >
                            </td>
                            <td>{{ $row->slug }}</td>
                            <td>
                                <span
                                    class="status"
                                    data-status="{{ $row->status }}"
                                    >{{ $row->status }}</span
                                >
                            </td>
                            <td>{{ $row->created_at }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="empty">
                                No tenants yet. Register a local pilot account
                                from the public website.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
