@extends ('layouts.manufacturer')
@section ('title','Vendor directory')
@section ('description','Manage the commercial and compliance profile of your subcontractors.')
@section ('content')
    <section class="panel">
        <div class="vm-nav">
            @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.createVendor'))
                <a
                    class="button"
                    href="{{ route('vendormaster.create',$workspace->slug) }}"
                    >Create vendor</a
                ><a href="{{ route('vendormaster.import',$workspace->slug) }}"
                    >Import CSV</a
                >
            @endif
            <a
                href="{{ route('vendormaster.export',[$workspace->slug,'q'=>request('q'),'status'=>request('status')]) }}"
                >Export filtered CSV</a
            >
        </div>
        <form class="vm-filter" method="get">
            <label
                >Search<input
                    name="q"
                    value="{{ request('q') }}"
                    maxlength="100"
                    placeholder="Code, name or GSTIN" /></label
            ><label
                >Status<select name="status">
                    <option value="">All statuses</option>
                    @foreach (config('reference.vendor_master.statuses') as $s => $label)
                        <option value="{{ $s }}" @selected (request('status')===$s)>
                            {{ $label }}
                        </option>
                    @endforeach</select></label
            ><button class="button">Search</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Vendor</th>
                        <th>GSTIN</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $v)
                        <tr>
                            <td>{{ $v->code }}</td>
                            <td>
                                {{ $v->display_name }}<small
                                    class="vm-sub"
                                    >{{ $v->legal_name }}</small
                                >
                            </td>
                            <td>{{ $v->gstin??'—' }}</td>
                            <td>{{ $v->status }}</td>
                            <td>
                                @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.getVendor'))
                                    <a
                                        href="{{ route('vendormaster.show',[$workspace->slug,$v->id]) }}"
                                        >Profile</a
                                    >
                                @endif
                                @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-03.listRates'))
                                    <a
                                        href="{{ route('vendormaster.rates',[$workspace->slug,$v->id]) }}"
                                        >Rates</a
                                    >
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">No matching vendors.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('vendormaster.partials.pager')
    </section>
@endsection
