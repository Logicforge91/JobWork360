@extends ('layouts.manufacturer')
@section ('title','Vendor contacts')
@section ('content')
    @include ('vendormaster.partials.nav')
    @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.createContact')&&$vendor->status==='active')
        <section class="panel">
            <h2>Add contact (no portal access)</h2>
            <form
                class="vm-form"
                method="post"
                action="{{ route('vendormaster.contact.store',[$workspace->slug,$vendor->id]) }}"
            >
                @include ('vendormaster.partials.key')
                <label>Name<input required name="name" maxlength="160" /></label
                ><label
                    >Email<input
                        required
                        type="email"
                        name="email"
                        maxlength="255" /></label
                ><label>Phone<input name="phone" maxlength="80" /></label>
                <div><button class="button">Add contact</button></div>
            </form>
        </section>
    @endif
    <section class="panel">
        <h2>Directory</h2>
        @forelse ($items as $c)
            <article class="vm-record">
                <strong>{{ $c->name }}</strong>
                <p>{{ $c->email }} · {{ $c->phone??'—' }} · {{ $c->status }}</p>
                @if ($c->status==='active'&&$vendor->status==='active'&&\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.updateContact'))
                    <form
                        class="vm-form"
                        method="post"
                        action="{{ route('vendormaster.contact.update',[$workspace->slug,$vendor->id,$c->id]) }}"
                    >
                        @include ('vendormaster.partials.key')
                        <input
                            type="hidden"
                            name="expected_updated_at"
                            value="{{ $c->updated_at }}"
                        /><label
                            >Name<input
                                name="name"
                                required
                                maxlength="160"
                                value="{{ $c->name }}" /></label
                        ><label
                            >Phone<input
                                name="phone"
                                maxlength="80"
                                value="{{ $c->phone }}"
                        /></label>
                        <div>
                            <button class="button subtle">
                                Update contact
                            </button>
                        </div>
                    </form>
                @endif
            </article>
        @empty
            <p>No contacts.</p>
        @endforelse
        @include ('vendormaster.partials.pager')
    </section>
@endsection
