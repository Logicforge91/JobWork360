@extends ('layouts.manufacturer')
@section ('title','Material master')
@section ('description','Manage base units, lot requirements, categories and reorder thresholds.')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    <section class="panel">
        <div class="vm-nav">
            @if ($can('mas-02.createItem'))
                <a
                    class="button"
                    href="{{ route('inventory.create',$workspace->slug) }}"
                    >Create material</a
                >
            @endif
            <a
                href="{{ route('inventory.export',[$workspace->slug,'q'=>request('q'),'category'=>request('category')]) }}"
                >Export CSV</a
            >
        </div>
        <form method="get" class="vm-filter">
            <label
                >Search<input
                    name="q"
                    value="{{ request('q') }}"
                    maxlength="100" /></label
            ><label
                >Category<input
                    name="category"
                    value="{{ request('category') }}"
                    maxlength="100" /></label
            ><button class="button">Search</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Description</th>
                        <th>Category</th>
                        <th>Base unit ID</th>
                        <th>Precision</th>
                        <th>Reorder level</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $row)
                        <tr>
                            <td>{{ $row->sku }}</td>
                            <td>{{ $row->description }}</td>
                            <td>{{ $row->category??'—' }}</td>
                            <td>{{ $row->base_uom_id }}</td>
                            <td>{{ $row->precision_digits }}</td>
                            <td>{{ $row->reorder_level }}</td>
                            <td>{{ $row->status }}</td>
                            <td>
                                @if ($can('mas-02.updateItem')&&$row->status==='active')
                                    <a
                                        href="{{ route('inventory.edit',[$workspace->slug,$row->id]) }}"
                                        >Edit</a
                                    >
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">No materials found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('vendormaster.partials.pager')
    </section>
@endsection
