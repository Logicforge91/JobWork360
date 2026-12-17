@extends ('layouts.manufacturer')
@section ('title','Vendor onboarding')
@section ('description','Create a basic vendor record and invite a contact.')
@section ('content')
    <section class="panel">
        <h2>Register subcontractor</h2>
        <p><a href="{{ route('vendoradmin.reports',$workspace->slug) }}">Review pending material receipt reports</a></p>
        <form
            class="vendor-form"
            action="{{ route('vendoradmin.create',$workspace->slug) }}"
            method="post"
        >
            @csrf
            <label for="code">Vendor code</label
            ><input
                id="code"
                name="code"
                required
                maxlength="32"
                value="{{ old('code') }}"
            /><label for="legal_name">Legal name</label
            ><input
                id="legal_name"
                name="legal_name"
                required
                maxlength="160"
                value="{{ old('legal_name') }}"
            /><label for="display_name">Display name</label
            ><input
                id="display_name"
                name="display_name"
                required
                maxlength="160"
                value="{{ old('display_name') }}"
            /><button class="button">Create vendor</button>
        </form>
    </section>
    <section class="panel">
        <h2>Vendor directory</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Vendor</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->code }}</td>
                            <td>{{ $item->display_name }}</td>
                            <td>{{ $item->status }}</td>
                            <td>
                                <a
                                    href="{{ route('vendoradmin.show',[$workspace->slug,$item->id]) }}"
                                    >Manage contacts</a
                                >
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No vendors registered.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="vendor-pagination">
            @if ($items->previousPageUrl())
                <a href="{{ $items->previousPageUrl() }}">Previous</a>
            @endif
            <span>Page {{ $items->currentPage() }}</span>
            @if ($items->hasMorePages())
                <a href="{{ $items->nextPageUrl() }}">Next</a>
            @endif
        </div>
    </section>
@endsection
