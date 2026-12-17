@extends ('layouts.manufacturer')
@section ('title','Low stock review')
@section ('description','On-demand comparison of available stock and the material reorder threshold at each assigned site. No automatic purchase orders or notifications.')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    <section class="panel">
        <form method="get" class="vm-filter">
            <label
                >Site<select name="site">
                    @foreach ($sites as $s)
                        <option
                            value="{{ $s->id }}"
                            @selected ((string)$site===(string)$s->id)
                        >
                            {{ $s->name }}
                        </option>
                    @endforeach</select></label
            ><button class="button">Review</button>
        </form>
    </section>
    @php ($columns=['sku','description','available','reorder_level'])
    @include ('inventory.table')
@endsection
