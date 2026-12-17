@extends ('layouts.auth')
@section ('title','Register workspace')
@section ('heading','Create your pilot workspace')
@section ('content')
    <p class="auth-subtitle">Create an isolated company workspace. No payment or manufacturing permissions are granted.</p>
    <form method="POST" action="{{ route('register') }}" class="auth-form">
        @csrf
        <label for="name">Your name</label
        ><input
            id="name"
            name="name"
            autocomplete="name"
            value="{{ old('name') }}"
            maxlength="160"
            required
        />
        <label for="company">Legal company name</label
        ><input
            id="company"
            name="company"
            autocomplete="organization"
            value="{{ old('company') }}"
            maxlength="160"
            required
        />
        <label for="email">Work email</label
        ><input
            id="email"
            name="email"
            type="email"
            autocomplete="username"
            value="{{ old('email') }}"
            maxlength="255"
            required
        />
        <label for="password">Password</label
        ><input
            id="password"
            name="password"
            type="password"
            autocomplete="new-password"
            minlength="12"
            maxlength="72"
            required
        /><small
            >Use a unique password of at least 12 characters (maximum 72
            bytes).</small
        >
        <label for="password_confirmation">Confirm password</label
        ><input
            id="password_confirmation"
            name="password_confirmation"
            type="password"
            autocomplete="new-password"
            required
        />
        <label class="auth-check"
            ><input type="checkbox" name="consent" value="1" required /><span
                >I have read the
                <a href="{{ route('privacy') }}">privacy notice</a> and
                understand this is a pilot workspace.</span
            ></label
        >
        <button class="button button-primary auth-submit">
            Create workspace
        </button>
    </form>
    <p class="auth-bottom">Already registered? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
