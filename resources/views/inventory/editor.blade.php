@extends ('layouts.manufacturer')
@section ('title',$item?'Edit material':'Create material')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    <section class="panel">
        <form
            method="post"
            class="vm-form"
            action="{{ $item?route('inventory.update',[$workspace->slug,$item->id]):route('inventory.save.store',$workspace->slug) }}"
        >
            @include ('inventory.key')
            @if ($item)
                <input
                    type="hidden"
                    name="version"
                    value="{{ $item->profile_version }}"
                />
                <p>SKU {{ $item->sku }} · Base unit #{{ $item->base_uom_id }} · Precision {{ $item->precision_digits }} (immutable)</p>
            @else
                <label
                    >SKU<input
                        name="sku"
                        maxlength="120"
                        required
                        value="{{ old('sku') }}" /></label
                ><label
                    >Base unit<select name="base_uom_id" required>
                        <option value="">Choose unit</option>
                        @foreach ($units as $u)
                            <option
                                value="{{ $u->id }}"
                                @selected (old('base_uom_id')==$u->id)
                            >
                                {{ $u->code }} — {{ $u->name }} ({{ $u->precision_digits }} decimals)
                            </option>
                        @endforeach</select></label
                ><label
                    >Precision digits<input
                        type="number"
                        name="precision_digits"
                        min="0"
                        max="6"
                        value="{{ old('precision_digits',0) }}"
                        required /></label
                ><label
                    >Batch tracking<select name="batch_required">
                        <option value="1">Required</option>
                        <option value="0">
                            Not required (use an explicit generic lot for stock)
                        </option>
                    </select></label
                >
            @endif
            <label
                >Description<input
                    name="description"
                    maxlength="255"
                    required
                    value="{{ old('description',$item->description??'') }}" /></label
            ><label
                >Category<input
                    name="category"
                    maxlength="100"
                    value="{{ old('category',$item->category??'') }}" /></label
            ><label
                >Reorder level in base units<input
                    name="reorder_level"
                    inputmode="decimal"
                    required
                    value="{{ old('reorder_level',$item->reorder_level??'0') }}" /></label
            ><button class="button">Save material</button>
        </form>
    </section>
    @if ($item&&$item->status==='active'&&$can('mas-02.retireItem'))
        <section class="panel">
            <h2>Retire unused material</h2>
            <p>Materials with existing batch, conversion, rate or job references cannot be retired here.</p>
            <form
                method="post"
                class="vm-form"
                action="{{ route('inventory.retire',[$workspace->slug,$item->id]) }}"
            >
                @include ('inventory.key')
                <input
                    type="hidden"
                    name="version"
                    value="{{ $item->profile_version }}"
                /><label
                    >Reason<textarea
                        name="reason"
                        maxlength="500"
                        required
                    ></textarea></label
                ><button class="button">Retire unused material</button>
            </form>
        </section>
    @endif
@endsection
