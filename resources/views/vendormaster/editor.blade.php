@extends ('layouts.manufacturer')
@section ('title',$vendor?'Edit vendor':'New vendor')
@section ('content')
    @if ($vendor) @include ('vendormaster.partials.nav')@endif
    <section class="panel">
        <form
            class="vm-form"
            method="post"
            action="{{ $vendor?route('vendormaster.update',[$workspace->slug,$vendor->id]):route('vendormaster.store',$workspace->slug) }}"
        >
            @include ('vendormaster.partials.key')
            @if ($vendor)
                <input
                    type="hidden"
                    name="version"
                    value="{{ $vendor->profile_version }}"
                />
                <p>Code: {{ $vendor->code }}</p>
            @else
                <label
                    >Vendor code<input
                        name="code"
                        maxlength="32"
                        required
                        value="{{ old('code') }}"
                /></label>
            @endif
            @foreach (['legal_name'=>'Legal name','display_name'=>'Display name','gstin'=>'GSTIN (optional)'] as $key=>$label)
                <label
                    >{{ $label }}<input
                        name="{{ $key }}"
                        value="{{ old($key,$vendor?->{$key}) }}"
                        maxlength="{{ $key==='gstin'?15:160 }}"
                        @required ($key!=='gstin')
                /></label>
            @endforeach
            @foreach (['line1'=>'Address line 1','line2'=>'Address line 2','city'=>'City','state'=>'State','postal_code'=>'PIN code'] as $key=>$label)
                <label
                    >{{ $label }}<input
                        name="{{ $key }}"
                        value="{{ old($key,($vendor?->address_json??[])[$key]??'') }}"
                        maxlength="{{ $key==='postal_code'?6:(in_array($key,['city','state'])?100:200) }}"
                /></label>
            @endforeach
            <label
                >Payment terms (days)<input
                    type="number"
                    name="payment_days"
                    min="0"
                    max="365"
                    value="{{ old('payment_days',($vendor?->terms_json??[])['payment_days']??'') }}"
            /></label>
            <div><button class="button">Save vendor</button></div>
        </form>
    </section>
@endsection
