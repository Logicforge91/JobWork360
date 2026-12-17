@extends ('layouts.team')
@section ('title','Access audit')
@section ('description','Tenant-scoped team changes, recorded in the same transaction as the action.')
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Time (UTC)</th>
                        <th>Actor ID</th>
                        <th>Action</th>
                        <th>Resource</th>
                        <th>Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->occurred_at }}</td>
                            <td>{{ $item->actor_user_id??'CLI' }}</td>
                            <td>{{ $item->action_code }}</td>
                            <td>
                                {{ $item->resource_type }} #{{ $item->resource_id }}
                            </td>
                            <td>{{ $item->reason }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">No team audit entries.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('platform.partials.pager')
    </section>
@endsection
