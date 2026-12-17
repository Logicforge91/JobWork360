@extends ('layouts.auth')
@section ('title','Reset password')
@section ('heading','Set a new password')
@section ('content')
    <p class="auth-subtitle">Choose a unique password. Existing sessions will be revoked; MFA will still be required.</p>
    <form
        action="{{ route('password.update') }}"
        method="POST"
        class="auth-form"
    >
        @csrf
        <input type="hidden" name="token" value="{{ $token }}" /><label
            for="password"
            >New password</label
        ><input
            id="password"
            name="password"
            type="password"
            autocomplete="new-password"
            required
            minlength="12"
            maxlength="72"
        /><label for="password_confirmation">Confirm password</label
        ><input
            id="password_confirmation"
            name="password_confirmation"
            type="password"
            autocomplete="new-password"
            required
        /><button class="button button-primary auth-submit">
            Update password
        </button>
    </form>
    <p class="auth-bottom"><a href="{{ route('password.request') }}">Request another link</a></p>
@endsection
