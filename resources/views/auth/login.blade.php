@extends ('layouts.auth')
@section ('title','Sign in')
@section ('heading','Welcome back')
@section ('content')
    <p class="auth-subtitle">Sign in with your work email. Multi-factor authentication follows.</p>
    <form method="POST" action="{{ route('login') }}" class="auth-form">
        @csrf
        <label for="email">Work email</label
        ><input
            id="email"
            name="email"
            type="email"
            autocomplete="username"
            value="{{ old('email') }}"
            maxlength="255"
            required
            autofocus
        />
        <div class="auth-label-row">
            <label for="password">Password</label
            ><a href="{{ route('password.request') }}">Forgot password?</a>
        </div>
        <input
            id="password"
            name="password"
            type="password"
            autocomplete="current-password"
            required
            maxlength="72"
        />
        <button class="button button-primary auth-submit">Sign in →</button>
    </form>
    @if (config('access.registration'))
        <p class="auth-bottom">New company? <a href="{{ route('register') }}">Register a pilot workspace</a></p>
    @else
        <p class="auth-bottom">Need access? <a href="{{ route('contact') }}">Contact the project team</a>.</p>
    @endif
@endsection
