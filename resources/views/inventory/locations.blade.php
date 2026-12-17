@extends ('layouts.manufacturer')
@section ('title','Stock locations')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    @if ($owner)
        <section class="panel">
            <h2>Create physical location</h2>
            <form
                class="vm-form"
                method="post"
                action="{{ route('inventory.location.store',$workspace->slug) }}"
            >
                @include ('inventory.key')
                <label
                    >Warehouse<select name="warehouse_id" required>
                        <option value="">Choose warehouse</option>
                        @foreach ($warehouses as $wh)
                            <option value="{{ $wh->id }}">
                                {{ $wh->name }} · Site #{{ $wh->site_id }}
                            </option>
                        @endforeach</select></label
                ><label
                    >Location code<input
                        name="code"
                        required
                        maxlength="100" /></label
                ><button class="button">Create location</button>
            </form>
        </section>
    @endif
    @php ($columns=['id','code','site_id','warehouse_id','bucket','status'])
    @include ('inventory.table')
@endsection
