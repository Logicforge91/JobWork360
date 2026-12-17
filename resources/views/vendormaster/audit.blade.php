@extends ('layouts.manufacturer')
@section ('title','Vendor master audit')
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>UTC time</th>
                        <th>Actor ID</th>
                        <th>Action</th>
                        <th>Resource</th>
                        <th>Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $e)
                        <tr>
                            <td>{{ $e->occurred_at }}</td>
                            <td>{{ $e->actor_user_id }}</td>
                            <td>{{ $e->action_code }}</td>
                            <td>
                                {{ $e->resource_type }} #{{ $e->resource_id }}
                            </td>
                            <td>{{ $e->reason }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">No events.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('vendormaster.partials.pager')
    </section>
@endsection
