@extends ('layouts.platform')
@section ('title','Reports')
@section ('heading','Platform reports')
@section ('description','Live registry counts and indicative plan value. No financial settlement or actual revenue data is collected.')
@section ('content')
    @include ('platform.partials.metrics')
    <section class="panel">
        <h2>Nominal monthly plan value</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Currency</th>
                        <th>Sum of effective active plan prices</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($nominalMonthly as $row)
                        <tr>
                            <td>{{ $row->currency }}</td>
                            <td>{{ $row->amount }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2">
                                No effective active subscriptions.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="muted">Trials, suspended tenants and expired assignments are excluded. Counts are distinct tenants; value sums assignments. Any overlapping legacy records require reconciliation before financial use.</p>
    </section>
    <section class="panel">
        <h2>Report definitions</h2>
        <dl class="facts">
            <dt>Active tenant</dt>
            <dd>Tenant registry status is active.</dd>
            <dt>Effective assignment</dt>
            <dd>
                Start ≤ current UTC time &lt; end; trial or active; tenant
                active.
            </dd>
            <dt>Expiring</dt>
            <dd>Effective assignment with end date in the next 30 days.</dd>
            <dt>Nominal monthly value</dt>
            <dd>
                Plan monthly price × effective active assignment count per
                price; not a cash or accrual report.
            </dd>
        </dl>
    </section>
@endsection
