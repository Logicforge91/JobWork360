@extends ('layouts.auth')
@section ('title','Multi-factor authentication')
@section ('heading', $secret ? 'Set up two-step verification' : 'Verify your identity')
@section ('content')
    <div class="security-callout"><strong>{{ $secret ? 'Step 1 of 2 · Set up your authenticator' : 'Two-step verification' }}</strong><span>Your code protects every workspace and sensitive action.</span></div>
    @if ($secret)
        <p class="auth-subtitle">In your authenticator app, add a time-based account named JobWork360. Enter this setup key manually. Use SHA-1, six digits and a 30-second interval. Keep the key private.</p>
        <div class="auth-secret">
            <small>Setup key</small><code>{{ $secret }}</code>
        </div>
    @else
        <p class="auth-subtitle">Enter the current six-digit code from your authenticator, or one unused recovery code.</p>
    @endif
    <form method="POST" action="{{ route('mfa.verify') }}" class="auth-form">
        @csrf
        <label
            for="code"
            >{{ $secret ? 'Authenticator code' : 'Verification or recovery code' }}</label
        ><input
            id="code"
            name="code"
            type="text"
            autocomplete="one-time-code"
            @if ($secret) inputmode="numeric" pattern="[0-9]{6}" maxlength="6" @else maxlength="32" @endif
            required
            autofocus
        /><button class="button button-primary auth-submit">
            {{ $secret ? 'Enable verification' : 'Verify and continue' }}
        </button>
    </form>
    @include ('auth.logout-form')
@endsection
