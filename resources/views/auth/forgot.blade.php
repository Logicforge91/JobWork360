@extends ('layouts.auth')
@section ('title','Password recovery')
@section ('heading','Recover your account')
@section ('content')
    <p class="auth-subtitle">Enter your account email. If eligible, you will receive a single-use reset link.</p>
    <form
        action="{{ route('password.email') }}"
        method="POST"
        class="auth-form"
    >
        @csrf
        <label for="email">Work email</label
        ><input
            id="email"
            name="email"
            type="email"
            autocomplete="email"
            value="{{ old('email') }}"
            required
            maxlength="255"
        /><button class="button button-primary auth-submit">
            Send reset link
        </button>
    </form>
    <p class="auth-bottom"><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
