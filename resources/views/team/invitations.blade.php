@extends ('layouts.team')
@section ('title','Employee invitations')
@section ('description','Invite employees by email with one initial role and site. Links expire after 48 hours.')
@section ('content')
    <section class="panel">
        <h2>New invitation</h2>
        <form
            method="post"
            action="{{ route('team.invitations.store',$workspace->slug) }}"
            class="stack"
            data-confirm="Send an invitation to the specified employee?"
        >
            <label
                >Work email<input
                    type="email"
                    name="email"
                    required
                    maxlength="255"
                    value="{{ old('email') }}"
            /></label>
            <div class="form-grid">
                <label
                    >Initial role<select name="role_id" required>
                        <option value="">Select role</option>
                        @foreach ($roles as $role)
                            <option
                                value="{{ $role->id }}"
                                @selected ((string)old('role_id')===(string)$role->id)
                            >
                                {{ $role->name }}
                            </option>
                        @endforeach</select></label
                ><label
                    >Initial site<select name="site_id" required>
                        <option value="">Select site</option>
                        @foreach ($sites as $site)
                            <option
                                value="{{ $site->id }}"
                                @selected ((string)old('site_id')===(string)$site->id)
                            >
                                {{ $site->name }}
                            </option>
                        @endforeach</select
                ></label>
            </div>
            @include ('team.command')
            <button class="button primary" type="submit">
                Send invitation
            </button>
        </form>
    </section>
    <section class="panel">
        <h2>Invitation history</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Expires (UTC)</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->email }}</td>
                            <td>{{ $item->expires_at }}</td>
                            <td>
                                {{ $item->accepted_at?'Accepted':($item->revoked_at?'Revoked':(\Illuminate\Support\Carbon::parse($item->expires_at)->isPast()?'Expired':'Pending')) }}
                            </td>
                            <td>
                                @if (!$item->accepted_at && !$item->revoked_at)
                                    <details>
                                        <summary>Manage invitation</summary>
                                        @foreach (['resend'=>'Rotate & resend','revoke'=>'Revoke'] as $action=>$label)
                                            <form
                                                method="post"
                                                class="stack"
                                                action="{{ route('team.invitations.'.$action,[$workspace->slug,$item->id]) }}"
                                                data-confirm="{{ $label }}?"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="dummy"
                                                    value=""
                                                />
                                                @include ('team.command')
                                                <button
                                                    class="button {{ $action==='revoke'?'danger':'subtle' }}"
                                                    type="submit"
                                                >
                                                    {{ $label }}
                                                </button>
                                            </form>
                                        @endforeach
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No invitations yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('platform.partials.pager')
    </section>
@endsection
