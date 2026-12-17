@extends ('layouts.team')
@section ('title','Employee access')
@section ('description','Update roles, authorised sites and tenant membership status.')
@section ('content')
    <section class="panel">
        <h2>{{ $member->name }}</h2>
        <p>{{ $member->email }} · {{ $member->status }}</p>
        @if ((string)$member->id===(string)$workspace->membership_id || in_array($ownerId,$roleIds,true) || $member->revoked_at || !in_array($member->status,['active','suspended'],true))
            <p>This membership is protected or requires a reviewed recovery process.</p>
        @else
            <form
                method="post"
                action="{{ route('team.members.update',[$workspace->slug,$member->id]) }}"
                class="stack"
                data-confirm="Replace role and site grants for this employee?"
            >
                <input
                    type="hidden"
                    name="version"
                    value="{{ $member->access_version }}"
                /><label
                    >Membership status<select name="status">
                        <option
                            value="active"
                            @selected (old('status',$member->status)==='active')
                        >
                            Active
                        </option>
                        <option
                            value="suspended"
                            @selected (old('status',$member->status)==='suspended')
                        >
                            Suspended
                        </option>
                    </select></label
                >
                <fieldset>
                    <legend>Roles (at least one)</legend>
                    @forelse ($roles as $role)
                        <label class="permission"
                            ><input
                                type="checkbox"
                                name="role_ids[]"
                                value="{{ $role->id }}"
                                @checked (in_array((string)$role->id,old('role_ids',$roleIds)??[],true))
                            />{{ $role->name }}</label
                        >
                    @empty
                        <p>No assignable roles.</p>
                    @endforelse
                </fieldset>
                <fieldset>
                    <legend>Sites (at least one)</legend>
                    @forelse ($sites as $site)
                        <label class="permission"
                            ><input
                                type="checkbox"
                                name="site_ids[]"
                                value="{{ $site->id }}"
                                @checked (in_array((string)$site->id,old('site_ids',$siteIds)??[],true))
                            />{{ $site->name }} · {{ $site->code }}</label
                        >
                    @empty
                        <p>No active sites.</p>
                    @endforelse
                </fieldset>
                @include ('team.command')
                <button class="button primary" type="submit">
                    Save access
                </button>
            </form>
        @endif
    </section>
    <a href="{{ route('team.members.index',$workspace->slug) }}"
        >Back to employees</a
    >
@endsection
