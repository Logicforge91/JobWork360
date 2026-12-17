@extends ('layouts.platform')
@section ('title','Tenants')
@section ('heading','Tenant directory')
@section ('description','Search registered companies and review their workspace status. No access to their manufacturing records.')
@section ('content')
<section class="panel">
    <form
        method="get"
        action="{{ route('platform.tenants.index') }}"
        class="filters"
    >
        <label
            >Company or slug<input
                name="q"
                maxlength="100"
                value="{{ request('q') }}"
                placeholder="Search companies" /></label
        ><label
            >Status<select name="status">
                <option value="">All statuses</option>
                @foreach (config('reference.platform.tenant_statuses') as $s => $label)
                    <option value="{{ $s }}" @selected (request('status')===$s)>
                        {{ $label }}
                    </option>
                @endforeach</select></label
        ><button class="button primary" type="submit">Filter</button
        ><a class="button subtle" href="{{ route('platform.tenants.index') }}"
            >Clear</a
        >
    </form>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Company</th>
                    <th>Slug</th>
                    <th>Timezone</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tenants as $tenant)
                    <tr>
                        <td><strong>{{ $tenant->legal_name }}</strong></td>
                        <td>{{ $tenant->slug }}</td>
                        <td>{{ $tenant->timezone }}</td>
                        <td>
                            <span
                                class="status"
                                data-status="{{ $tenant->status }}"
                                >{{ $tenant->status }}</span
                            >
                        </td>
                        <td>
                            <a
                                href="{{ route('platform.tenants.show',$tenant->id) }}"
                                >Open →</a
                            >
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty">No matching tenants.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include ('platform.partials.pager',['items'=>$tenants])
</section>
<p class="muted">New pilot tenants are created through verified self-registration. Operator invitation and retry-provisioning workflows are deferred.</p>
@endsections
