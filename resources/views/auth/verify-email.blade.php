@extends ('layouts.auth')
@section ('title','Verify email')
@section ('heading','Verify your email')
@section ('content')
    <p class="auth-subtitle">Check the inbox for <strong>{{ auth()->user()->email }}</strong>. Open the verification link and confirm while signed in. The link expires in one hour.</p>
    <form
        method="POST"
        action="{{ route('verification.send') }}"
        class="auth-form"
    >
        @csrf
        <button class="button button-primary auth-submit">
            Resend verification email
        </button>
    </form>
    @include ('auth.logout-form')
@endsection
