@extends ('layouts.vendor')
@section ('title','Assigned jobs')
@section ('description','Published, approved jobs only.')
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>
                                {{ $item->display_no ?? ('Job #'.$item->id) }}
                            </td>
                            <td>{{ $item->status }}</td>
                            <td>
                                <a
                                    href="{{ route('vendor.job',[...$scope,$item->id]) }}"
                                    >View details</a
                                >
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3">No published jobs assigned.</td>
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
@endsection
