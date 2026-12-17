@extends ('layouts.team')
@section ('title','Roles & permissions')
@section ('description','Configure operation-level grants without delegating protected administration.')
@section ('actions')
    <a
        class="button primary"
        href="{{ route('team.roles.create',$workspace->slug) }}"
        >Create role</a
    >
@endsection
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Version</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($roles as $role)
                        <tr>
                            <td>
                                {{ $role->name }}
                                @if ((string)$role->id===$ownerId)
                                    <small>· Protected</small>
                                @endif
                            </td>
                            <td>{{ $role->status }}</td>
                            <td>{{ $role->access_version }}</td>
                            <td>
                                <a
                                    href="{{ route('team.roles.show',[$workspace->slug,$role->id]) }}"
                                    >View role</a
                                >
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No roles available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
