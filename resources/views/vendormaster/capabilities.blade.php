@extends ('layouts.manufacturer')
@section ('title','Vendor capabilities')
@section ('content')
    @include ('vendormaster.partials.nav')
    @if ($vendor->status==='active'&&\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.addCapability'))
        <section class="panel">
            <h2>Assign or update process capability</h2>
            <form
                class="vm-form"
                method="post"
                action="{{ route('vendormaster.capability.store',[$workspace->slug,$vendor->id]) }}"
            >
                @include ('vendormaster.partials.key')
                <label
                    >Process<select required name="process_id">
                        <option value="">Select process</option>
                        @foreach ($processes as $p)
                            <option value="{{ $p->id }}">
                                {{ $p->code }} — {{ $p->name }}
                            </option>
                        @endforeach</select></label
                ><label
                    >Status<select name="status">
                        <option>active</option>
                        <option>inactive</option>
                    </select></label
                ><label
                    >Notes<textarea name="notes" maxlength="1000"></textarea>
                </label>
                <div><button class="button">Save capability</button></div>
            </form>
            <p class="muted">First 500 active processes shown.</p>
        </section>
    @endif
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Process ID</th>
                        <th>Status</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $p)
                        <tr>
                            <td>{{ $p->process_id }}</td>
                            <td>{{ $p->status }}</td>
                            <td>{{ $p->notes }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3">No capabilities.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('vendormaster.partials.pager')
    </section>
@endsection
