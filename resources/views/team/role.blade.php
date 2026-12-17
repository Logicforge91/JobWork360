@extends ('layouts.team')
@section ('title',$role?'Role details':'Create role')
@section ('description','Select individual operation permissions by module. Workspace access is included automatically.')
@section ('content')
    @php ($readonly=$role && ((string)$role->id===$ownerId || $role->status!=='active' || array_diff($codes,array_merge([\App\Modules\Tenancy\Application\Services\TeamCatalogue::WORKSPACE],app(\App\Modules\Tenancy\Application\Services\TeamCatalogue::class)->assignable()->keys()->all()))))
    @if ($readonly)
        <section class="panel">
            <h2>{{ $role->name }}</h2>
            <p>Read-only role (protected, retired or contains unsupported grants).</p>
            <ul>
                @foreach ($codes as $code)
                    <li>{{ $code }}</li>
                @endforeach
            </ul>
        </section>
    @else
        <form
            method="post"
            action="{{ $role?route('team.roles.update',[$workspace->slug,$role->id]):route('team.roles.store',$workspace->slug) }}"
            data-confirm="Save role and revoke outstanding invitations for an edited role?"
            class="stack"
        >
            <section class="panel">
                <label
                    >Role name<input
                        name="name"
                        required
                        maxlength="160"
                        value="{{ old('name',$role?->name) }}"
                /></label>
                @if ($role)
                    <input
                        type="hidden"
                        name="version"
                        value="{{ $role->access_version }}"
                    />
                @endif
                @include ('team.command')
            </section>
            @foreach ($groups as $module=>$permissions)
                <details class="panel" @if ($loop->first) open @endif>
                    <summary>
                        {{ $module }} · {{ count($permissions) }} operations
                    </summary>
                    <div class="permission-grid">
                        @foreach ($permissions as $code=>$label)
                            <label class="permission"
                                ><input
                                    type="checkbox"
                                    name="permissions[]"
                                    value="{{ $code }}"
                                    @checked (in_array($code,old('permissions',$codes)??[],true))
                                /><span
                                    >{{ $label }}<small
                                        >{{ $code }}</small
                                    ></span
                                ></label
                            >
                        @endforeach
                    </div>
                </details>
            @endforeach
            <button class="button primary" type="submit">Save role</button>
        </form>
        @if ($role)
            <section class="panel">
                <h2>Retire role</h2>
                <p class="muted">Reassign all members before retiring. No records are deleted.</p>
                <form
                    method="post"
                    action="{{ route('team.roles.retire',[$workspace->slug,$role->id]) }}"
                    class="stack"
                    data-confirm="Retire this role?"
                >
                    <input
                        type="hidden"
                        name="version"
                        value="{{ $role->access_version }}"
                    />
                    @include ('team.command')
                    <button class="button danger" type="submit">
                        Retire role
                    </button>
                </form>
            </section>
        @endif
    @endif
    <a href="{{ route('team.roles.index',$workspace->slug) }}">Back to roles</a>
@endsection
