@extends ('layouts.manufacturer')
@section ('title',$vendor->display_name)
@section ('description','Vendor master profile')
@section ('content')
    @include ('vendormaster.partials.nav')
    <section class="panel">
        <dl class="vm-details">
            <dt>Code</dt>
            <dd>{{ $vendor->code }}</dd>
            <dt>Legal name</dt>
            <dd>{{ $vendor->legal_name }}</dd>
            <dt>GSTIN</dt>
            <dd>{{ $vendor->gstin??'Not recorded' }}</dd>
            <dt>Status</dt>
            <dd>{{ $vendor->status }}</dd>
            <dt>Address</dt>
            <dd>
                {{ implode(', ',array_filter(array_intersect_key($vendor->address_json??[],array_flip(['line1','line2','city','state','postal_code'])))) }}
            </dd>
            <dt>Payment days</dt>
            <dd>
                {{ ($vendor->terms_json??[])['payment_days']??'Not recorded' }}
            </dd>
            <dt>Version</dt>
            <dd>{{ $vendor->profile_version }}</dd>
        </dl>
    </section>
    @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.suspendVendor')&&in_array($vendor->status,config('reference.vendor_master.transition_statuses'),true))
        <section class="panel">
            <h2>Vendor status</h2>
            <p>Suspension blocks vendor portal access and revokes outstanding invitations. Reactivation restores eligible existing memberships, not revoked invitations.</p>
            <form
                class="vm-form"
                method="post"
                action="{{ route('vendormaster.status',[$workspace->slug,$vendor->id]) }}"
            >
                @include ('vendormaster.partials.key')
                <input
                    type="hidden"
                    name="version"
                    value="{{ $vendor->profile_version }}"
                /><input
                    type="hidden"
                    name="status"
                    value="{{ $vendor->status==='active'?'suspended':'active' }}"
                /><label
                    >Reason<input required name="reason" maxlength="500"
                /></label>
                <div>
                    <button class="button">
                        {{ $vendor->status==='active'?'Suspend vendor':'Reactivate vendor' }}
                    </button>
                </div>
            </form>
        </section>
    @endif
@endsection
