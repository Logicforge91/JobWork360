@extends ('layouts.manufacturer')
@section ('title',ucfirst($kind))
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    @php ($permission=['units'=>'mas-02.createUnit','batches'=>'mas-02.createBatch','conversions'=>'mas-02.createItemUnit'][$kind])
    @if ($can($permission))
        <section class="panel">
            <h2>
                Create {{ $kind==='units'?'unit':($kind==='batches'?'batch':'conversion') }}
            </h2>
            <form
                class="vm-form"
                method="post"
                action="{{ route('inventory.'.(['units'=>'unit','batches'=>'batch','conversions'=>'conversion'][$kind]).'.store',$workspace->slug) }}"
            >
                @include ('inventory.key')
                @if ($kind==='units')
                    <label
                        >Code<input
                            name="code"
                            required
                            maxlength="32" /></label
                    ><label
                        >Name<input
                            name="name"
                            required
                            maxlength="160" /></label
                    ><label
                        >Dimension<select name="dimension">
                            @foreach (config('reference.inventory.dimensions') as $d => $label)
                                <option value="{{ $d }}">{{ $label }}</option>
                            @endforeach</select></label
                    ><label
                        >Precision digits<input
                            type="number"
                            name="precision_digits"
                            min="0"
                            max="6"
                            value="0"
                            required
                    /></label>
                @else
                    <label
                        >Material<select name="item_id" required>
                            <option value="">Choose material</option>
                            @foreach ($materials as $m)
                                <option value="{{ $m->id }}">
                                    {{ $m->sku }} — {{ $m->description }}
                                </option>
                            @endforeach</select
                    ></label>
                    @if ($kind==='batches')
                        <label
                            >Lot number<input
                                name="lot_no"
                                maxlength="120"
                                required /></label
                        ><label
                            >Manufactured on<input
                                type="date"
                                name="manufactured_on"
                        /></label>
                    @else
                        <label
                            >Alternate unit<select name="uom_id" required>
                                <option value="">Choose unit</option>
                                @foreach ($units as $u)
                                    <option value="{{ $u->id }}">
                                        {{ $u->code }} — {{ $u->name }}
                                    </option>
                                @endforeach</select></label
                        ><label
                            >Factor to base (one alternate unit × factor)<input
                                name="factor_to_base"
                                inputmode="decimal"
                                required
                        /></label>
                        <p>Conversion records are registered for later transaction use. Stock posting currently requires base quantities.</p>
                    @endif
                @endif
                <button class="button">Create record</button>
            </form>
        </section>
    @endif
    @php ($columns=['units'=>['id','code','name','dimension','precision_digits','status'],'batches'=>['id','item_id','lot_no','manufactured_on','status'],'conversions'=>['id','item_id','uom_id','factor_to_base','version','effective_from','effective_to','status']][$kind])
    @include ('inventory.table')
@endsection
