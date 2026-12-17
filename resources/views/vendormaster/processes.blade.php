@extends ('layouts.manufacturer')
@section ('title','Process catalogue')
@section ('content')
    @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.mas-01.createProcess'))
        <section class="panel">
            <h2>New process</h2>
            <form
                class="vm-form"
                method="post"
                action="{{ route('vendormaster.process.store',$workspace->slug) }}"
            >
                @include ('vendormaster.partials.key')
                <label>Code<input required name="code" maxlength="32" /></label
                ><label
                    >Name<input required name="name" maxlength="160"
                /></label>
                <div><button class="button">Add process</button></div>
            </form>
        </section>
    @endif
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $p)
                        <tr>
                            <td>{{ $p->code }}</td>
                            <td>{{ $p->name }}</td>
                            <td>{{ $p->status }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3">No processes.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('vendormaster.partials.pager')
    </section>
@endsection
