@extends ('layouts.manufacturer')
@section ('title','Vendor contacts and invitations')
@section ('description','Invite an authorised contact or revoke access.')
@section ('content')
    <section class="panel">
        <h2>{{ $vendor->display_name }}</h2>
        @if (config('vendormaster.enabled'))
            <p><a href="{{ route('vendormaster.show',[$workspace->slug,$vendor->id]) }}">Open vendor master</a></p>
        @endif
        <p>{{ $vendor->code }} · {{ $vendor->status }}</p>
        <form
            class="vendor-form"
            method="post"
            action="{{ route('vendoradmin.invite',[$workspace->slug,$vendor->id]) }}"
        >
            @csrf
            <label for="name">Contact name</label
            ><input id="name" name="name" maxlength="160" required /><label
                for="email"
                >Contact email</label
            ><input
                id="email"
                type="email"
                name="email"
                maxlength="255"
                required
            /><label for="phone">Phone (optional)</label
            ><input id="phone" name="phone" maxlength="80" />
            <p class="muted">Resubmitting an unaccepted contact rotates the invitation token and invalidates the previous link.</p>
            <button class="button">Send invitation</button>
        </form>
    </section>
    <section class="panel">
        <h2>Contacts</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($contacts as $contact)
                        <tr>
                            <td>{{ $contact->name }}</td>
                            <td>{{ $contact->email }}</td>
                            <td>{{ $contact->status }}</td>
                            <td>
                                @if ($contact->status==='active')
                                    <form
                                        method="post"
                                        action="{{ route('vendoradmin.disable',[$workspace->slug,$vendor->id,$contact->id]) }}"
                                    >
                                        @csrf
                                        <button class="button subtle">
                                            Disable access
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No contacts.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="vendor-pagination">
            @if ($contacts->previousPageUrl())
                <a href="{{ $contacts->previousPageUrl() }}">Previous</a>
            @endif
            <span>Page {{ $contacts->currentPage() }}</span>
            @if ($contacts->hasMorePages())
                <a href="{{ $contacts->nextPageUrl() }}">Next</a>
            @endif
        </div>
    </section>
    <section class="panel">
        <h2>Recent invitations</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Expires</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invitations as $i)
                        <tr>
                            <td>{{ $i->email }}</td>
                            <td>{{ $i->expires_at }}</td>
                            <td>
                                {{ $i->accepted_at?'Accepted':($i->revoked_at?'Revoked':(\Illuminate\Support\Carbon::parse($i->expires_at)->isPast()?'Expired':'Pending')) }}
                            </td>
                            <td>
                                @if (!$i->accepted_at && !$i->revoked_at)
                                    <form
                                        method="post"
                                        action="{{ route('vendoradmin.revoke',[$workspace->slug,$vendor->id,$i->id]) }}"
                                    >
                                        @csrf
                                        <button class="button subtle">
                                            Revoke
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No invitations.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <a href="{{ route('vendoradmin.index',$workspace->slug) }}"
        >Back to vendors</a
    >
@endsection
