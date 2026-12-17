<div class="job-fields">
    @if (!isset($line))
        <label
            >Material<select name="item_id" required>
                <option value="">Select material</option>
                @foreach ($choices['materials'] as $item)
                    <option
                        value="{{ $item->id }}"
                        @selected ((string)old('item_id')===(string)$item->id)
                    >
                        {{ $item->sku }} · {{ $item->description }} (base unit {{ $item->base_uom_id }})
                    </option>
                @endforeach</select
        ></label>
    @endif
    <label
        >Quantity (base unit)<input
            name="quantity"
            inputmode="decimal"
            required
            maxlength="19"
            value="{{ old('quantity',$line->quantity??'') }}"
    /></label>
    <label
        >Billing basis<select name="billing_basis" required>
            @foreach (config('reference.jobs.billing_basis') as $basis => $label)
                <option
                    value="{{ $basis }}"
                    @selected (old('billing_basis',$line->billing_basis??'dispatched')===$basis)
                >
                    {{ $label }}
                </option>
            @endforeach</select
    ></label>
</div>
