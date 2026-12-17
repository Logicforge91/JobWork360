@extends ('layouts.manufacturer')
@section ('title',$kind==='entities'?'Company profile':($kind==='sites'?'Manufacturing sites':'Warehouses'))
@section ('description','Organisation register. Codes and parent relationships are immutable after creation.')
@section ('actions')
    @if ($owner)
        <a
            class="button primary"
            href="{{ route('manufacturer.create',[$workspace->slug,$kind]) }}"
            >Add {{ strtolower($type['label']) }}</a
        >
    @endif
@endsection
@section ('content')
    <section class="panel">
        <h2>{{ $type['label'] }} register</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        @if ($kind==='entities')
                            <th>GSTIN</th>
                        @else
                            <th>Parent ID</th>
                        @endif
                        <th>Status</th>
                        @if ($owner)
                            <th>Action</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->code }}</td>
                            <td>{{ $item->{$type['name']} }}</td>
                            <td>
                                {{ $kind==='entities'?($item->gstin??'Not entered'):$item->{$type['parent']} }}
                            </td>
                            <td>
                                <span
                                    class="status"
                                    data-status="{{ $item->status }}"
                                    >{{ $item->status }}</span
                                >
                            </td>
                            @if ($owner)
                                <td>
                                    @if ($item->status==='active')
                                        <a
                                            class="button subtle"
                                            href="{{ route('manufacturer.edit',[$workspace->slug,$kind,$item->id]) }}"
                                            >Edit</a
                                        >
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                No records in your current access scope.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </section>
    <p class="muted">Retirement, stock-location provisioning and changes to parent relationships require later inventory lifecycle rules. Creating a warehouse does not create stock.</p>
@endsection
