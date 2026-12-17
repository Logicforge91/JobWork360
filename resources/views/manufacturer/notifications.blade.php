@extends ('layouts.manufacturer')
@section ('title','My notification deliveries')
@section ('description','Delivery status for your membership only. This release does not generate new operational notifications.')
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Channel</th>
                        <th>Status</th>
                        <th>Created (UTC)</th>
                        <th>Delivered (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->channel }}</td>
                            <td>{{ $item->status }}</td>
                            <td>{{ $item->created_at }}</td>
                            <td>{{ $item->delivered_at??'—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No deliveries recorded.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </section>
@endsection
