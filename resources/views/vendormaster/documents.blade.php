@extends ('layouts.manufacturer')
@section ('title','Vendor document register')
@section ('description','Record external reference numbers and expiry dates. No file upload or verification is provided.')
@section ('content')
    @include ('vendormaster.partials.nav')
    @if ($vendor->status==='active'&&\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.updateVendor'))
        <section class="panel">
            <form
                class="vm-form"
                method="post"
                action="{{ route('vendormaster.document.store',[$workspace->slug,$vendor->id]) }}"
            >
                @include ('vendormaster.partials.key')
                <label
                    >Type<select name="document_type">
                        @foreach (config('reference.vendor_master.document_types') as $type => $label)
                            <option value="{{ $type }}">{{ $label }}</option>
                        @endforeach</select></label
                ><label
                    >Reference number<input
                        required
                        name="reference"
                        maxlength="160" /></label
                ><label>Issue date<input type="date" name="issued_on" /></label
                ><label
                    >Expiry date<input type="date" name="expires_on"
                /></label>
                <div><button class="button">Register reference</button></div>
            </form>
        </section>
    @endif
    <section class="panel">
        @forelse ($items as $d)
            <article class="vm-record">
                <strong>{{ $d->document_type }} — {{ $d->reference }}</strong>
                <p>Issued {{ $d->issued_on??'—' }} · expires {{ $d->expires_on??'—' }} · {{ $d->status==='active'&&$d->expires_on&&$d->expires_on<now()->toDateString()?'Expired':$d->status }}</p>
                @if ($d->status==='active'&&\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.updateVendor'))
                    <form
                        class="vm-filter"
                        method="post"
                        action="{{ route('vendormaster.document.retire',[$workspace->slug,$vendor->id,$d->id]) }}"
                    >
                        @include ('vendormaster.partials.key')
                        <label
                            >Reason<input
                                name="reason"
                                required
                                maxlength="500" /></label
                        ><button class="button subtle">Retire reference</button>
                    </form>
                @endif
            </article>
        @empty
            <p>No document references.</p>
        @endforelse
        @include ('vendormaster.partials.pager')
    </section>
@endsection
