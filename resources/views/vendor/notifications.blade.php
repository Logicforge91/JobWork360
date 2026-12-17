@extends ('layouts.vendor')
@section ('title','Notification history')
@section ('description','Delivery records associated with your own membership.')
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Channel</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th>Delivered</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->channel }}</td>
                            <td>{{ $item->status }}</td>
                            <td>{{ $item->created_at }}</td>
                            <td>{{ $item->delivered_at ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No notifications available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="vendor-pagination">
            @if ($items->previousPageUrl())
                <a href="{{ $items->previousPageUrl() }}">Previous</a>
            @endif
            <span>Page {{ $items->currentPage() }}</span>
            @if ($items->hasMorePages())
                <a href="{{ $items->nextPageUrl() }}">Next</a>
            @endif
        </div>
        <p class="muted">Automatic operational notification generation is pending.</p>
    </section>
@endsection
