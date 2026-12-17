@extends ('layouts.manufacturer')
@section ('title','Stock movement ledger')
@section ('description','Append-only movement records for assigned sites; corrections require new postings.')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    <section class="panel">
        <form class="vm-filter" method="get">
            <label
                >Batch ID<input
                    name="batch_id"
                    value="{{ request('batch_id') }}" /></label
            ><button class="button">Filter</button>
        </form>
    </section>
    @php ($columns=['event_id','event_type','batch_id','from_code','to_code','base_quantity','posted_at'])
    @include ('inventory.table')
@endsection
