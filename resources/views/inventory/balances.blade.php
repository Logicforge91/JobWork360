@extends ('layouts.manufacturer')
@section ('title','Inventory balances')
@section ('description','Physical available-stock buckets within assigned sites. Quantities in material base units.')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    <section class="panel">
        <form class="vm-filter" method="get">
            <label
                >Location ID<input
                    name="location_id"
                    value="{{ request('location_id') }}" /></label
            ><label
                >Batch ID<input
                    name="batch_id"
                    value="{{ request('batch_id') }}" /></label
            ><button class="button">Filter</button>
        </form>
    </section>
    @php ($columns=['location_id','location_code','batch_id','lot_no','sku','quantity','reserved_qty','available_qty','row_version','updated_at'])
    @include ('inventory.table')
@endsection
