@extends ('layouts.team')
@section ('title','Employees & site access')
@section ('description','Manage internal memberships. Vendor identities are excluded.')
@section ('actions')
    <a
        class="button primary"
        href="{{ route('team.invitations.index',$workspace->slug) }}"
        >Invite employee</a
    >
@endsection
@section ('content')
    <section class="panel">
        <form class="filters" method="get">
            <label
                >Search name or email<input
                    name="search"
                    value="{{ $search }}"
                    maxlength="120" /></label
            ><button class="button subtle" type="submit">Search</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Membership status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $member)
                        <tr>
                            <td>{{ $member->name }}</td>
                            <td>{{ $member->email }}</td>
                            <td>{{ $member->status }}</td>
                            <td>
                                <a
                                    href="{{ route('team.members.show',[$workspace->slug,$member->id]) }}"
                                    >Manage access</a
                                >
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No matching employees.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('platform.partials.pager')
    </section>
@endsection
