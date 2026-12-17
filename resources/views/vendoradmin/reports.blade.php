@extends ('layouts.manufacturer')
@section ('title','Vendor receipt reports')
@section ('description','Read-only report queue for your assigned sites. No custody or stock posting occurs here.')
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Vendor</th>
                        <th>Allocation</th>
                        <th>Expected</th>
                        <th>Actual</th>
                        <th>Reason</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->display_name }}</td>
                            <td>#{{ $item->allocation_id }}</td>
                            <td>{{ $item->expected_qty }} {{ $item->unit }}</td>
                            <td>{{ $item->reported_qty }} {{ $item->unit }}</td>
                            <td>{{ $item->reason ?? '—' }}</td>
                            <td>{{ $item->status }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                No receipt reports for authorised sites.
                            </td>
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
    </section>
    <a href="{{ route('vendoradmin.index',$workspace->slug) }}"
        >Back to vendor onboarding</a
    >
@endsection
