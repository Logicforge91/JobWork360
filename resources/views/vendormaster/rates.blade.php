@extends ('layouts.manufacturer')
@section ('title','Commercial rates')
@section ('description','Versioned pricing with explicit approval and audited future end-date changes.')
@section ('content')
    @include ('vendormaster.partials.nav')
    @if ($vendor->status==='active'&&\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-03.createRate'))
        <section class="panel">
            <h2>New rate draft</h2>
            <p>INR only. Select a material's base UOM and an active vendor capability. Dates are UTC midnight; end date is exclusive. Choices show the first 500 active records per master.</p>
            <form
                class="vm-form"
                method="post"
                action="{{ route('vendormaster.rate.store',[$workspace->slug,$vendor->id]) }}"
            >
                @include ('vendormaster.partials.key')
                <label
                    >Material<select required name="item_id">
                        <option value="">Select</option>
                        @foreach ($materials as $m)
                            <option value="{{ $m->id }}">
                                {{ $m->sku }} — {{ $m->description }} (base UOM
                                #{{ $m->base_uom_id }})
                            </option>
                        @endforeach</select></label
                ><label
                    >Process<select required name="process_id">
                        <option value="">Select</option>
                        @foreach ($processes as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach</select></label
                ><label
                    >Billing UOM<select required name="uom_id">
                        <option value="">Select</option>
                        @foreach ($units as $u)
                            <option value="{{ $u->id }}">
                                {{ $u->code }} (#{{ $u->id }})
                            </option>
                        @endforeach</select></label
                ><label
                    >Billing basis<select name="billing_basis">
                        <option>accepted</option>
                        <option>processed</option>
                        <option>dispatched</option>
                    </select></label
                ><label
                    >Unit rate (INR)<input
                        required
                        name="unit_rate"
                        inputmode="decimal"
                        placeholder="25.00000000" /></label
                ><label
                    >Effective from<input
                        type="date"
                        required
                        name="effective_from" /></label
                ><label
                    >Effective to (optional)<input
                        type="date"
                        name="effective_to"
                /></label>
                <div><button class="button">Create draft</button></div>
            </form>
        </section>
    @endif
    <section class="panel">
        <h2>Rate versions</h2>
        @forelse ($items as $rate)
            <article class="vm-record">
                <h3>
                    #{{ $rate->id }} · v{{ $rate->version }} · {{ $rate->status }}
                </h3>
                <p>Item #{{ $rate->item_id }} · Process #{{ $rate->process_id }} · UOM #{{ $rate->uom_id }} · {{ $rate->billing_basis }}</p>
                <p><strong>INR {{ $rate->unit_rate }}</strong> · {{ $rate->effective_from }} to {{ $rate->effective_to??'open-ended' }}</p>
                @foreach ($rate->status==='draft'?['submit']:($rate->status==='submitted'?['approve','reject']:[]) as $action)
                    @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-03.'.$action.'Rate')&&$vendor->status==='active')
                        <form
                            class="vm-filter"
                            method="post"
                            action="{{ route('vendormaster.rate.transition',[$workspace->slug,$vendor->id,$rate->id]) }}"
                        >
                            @include ('vendormaster.partials.key')
                            <input
                                type="hidden"
                                name="action"
                                value="{{ $action }}"
                            /><label
                                >Reason<input
                                    name="reason"
                                    maxlength="500"
                                    required /></label
                            ><button class="button subtle">
                                {{ ucfirst($action) }}
                            </button>
                        </form>
                    @endif
                @endforeach
                @if ($rate->status==='approved'&&$vendor->status==='active'&&\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-03.approveRate'))
                    <form
                        class="vm-filter"
                        method="post"
                        action="{{ route('vendormaster.rate.close',[$workspace->slug,$vendor->id,$rate->id]) }}"
                    >
                        @include ('vendormaster.partials.key')
                        <input
                            type="hidden"
                            name="expected_end"
                            value="{{ $rate->effective_to }}"
                        /><label
                            >Future exclusive end<input
                                type="date"
                                required
                                name="effective_to" /></label
                        ><label
                            >Reason<input
                                name="reason"
                                maxlength="500"
                                required /></label
                        ><button class="button subtle">Shorten validity</button>
                    </form>
                @endif
            </article>
        @empty
            <p>No commercial rates.</p>
        @endforelse
        @include ('vendormaster.partials.pager')
    </section>
@endsection
