@extends ('layouts.auth')
@section ('title','Vendor invitation')
@section ('heading','Join your vendor workspace')
@section ('content')
    <p>You have been invited to {{ $invitation->display_name }} for {{ $invitation->legal_name }}.</p>
    <p>Invited account: {{ $invitation->email }}</p>
    @guest
        <p>Already have an account? <a href="{{ route('login') }}">Sign in</a> and reopen this invitation after MFA.</p>
        <form
            method="post"
            class="auth-form"
            action="{{ route('vendor.join.identity',[$invitation->slug,$token]) }}"
        >
            @csrf
            <label for="name">Name</label
            ><input
                name="name"
                id="name"
                required
                maxlength="160"
                autocomplete="name"
            /><label for="password">Password (12 characters minimum)</label
            ><input
                type="password"
                name="password"
                id="password"
                required
                minlength="12"
                maxlength="72"
                autocomplete="new-password"
            /><label for="password_confirmation">Confirm password</label
            ><input
                type="password"
                name="password_confirmation"
                id="password_confirmation"
                required
                autocomplete="new-password"
            /><label
                ><input type="checkbox" name="consent" value="1" required /> I
                have read the
                <a href="{{ route('privacy') }}">privacy notice</a>.</label
            ><button class="button" type="submit">
                Create invited account
            </button>
        </form>
    @else
        <p>Use the invited email, complete email verification and MFA, then accept.</p>
        <form
            action="{{ route('vendor.join.accept',[$invitation->slug,$token]) }}"
            method="post"
        >
            @csrf
            <button class="button">Accept invitation</button>
        </form>
        <p><a href="{{ route('workspaces') }}">Workspaces</a></p>
    @endguest
@endsection
