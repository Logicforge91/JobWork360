@extends ('layouts.auth')
@section ('title','Workspace invitation')
@section ('heading','Join an authorised workspace')
@section ('content')
    <p>Invitation to {{ $invitation->legal_name }}. Use the email address that received this invitation.</p>
    @auth
        @if ($verified)
            <form
                method="post"
                action="{{ route('team.invite.accept',[$invitation->slug,$token]) }}"
            >
                @csrf
                <button class="button button-primary auth-submit" type="submit">
                    Accept invitation
                </button>
            </form>
        @else
            <p>Complete identity verification and MFA, then reopen the original invitation link.</p>
            <a href="{{ route('workspaces') }}">Continue account setup</a>
        @endif
        @include ('auth.logout-form')
    @else
        <p>Already registered? <a href="{{ route('login') }}">Sign in</a>, finish MFA and reopen this link.</p>
        <form
            method="post"
            action="{{ route('team.invite.identity',[$invitation->slug,$token]) }}"
            class="auth-form"
        >
            @csrf
            <label
                >Display name<input
                    name="name"
                    required
                    maxlength="160"
                    autocomplete="name"
                    value="{{ old('name') }}" /></label
            ><label
                >Password<input
                    type="password"
                    name="password"
                    required
                    minlength="12"
                    maxlength="72"
                    autocomplete="new-password" /></label
            ><label
                >Confirm password<input
                    type="password"
                    name="password_confirmation"
                    required
                    autocomplete="new-password" /></label
            ><label
                ><input type="checkbox" name="consent" value="1" required /> I
                have read the
                <a href="{{ route('privacy') }}">privacy notice</a>.</label
            ><button class="button button-primary auth-submit" type="submit">
                Create invited identity
            </button>
        </form>
        <p>No workspace permissions are granted until you verify your email, finish MFA and accept the invitation.</p>
    @endauth
@endsection
