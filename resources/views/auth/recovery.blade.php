@extends ('layouts.auth')
@section ('title','Recovery codes')
@section ('heading','Save your recovery codes')
@section ('content')
    <p class="auth-subtitle">Each code works once if you lose access to your authenticator. Store them securely in a password manager. This page is shown once; the server stores only their digests.</p>
    <div class="auth-code-grid">
        @foreach ($codes as $code)
            <code>{{ $code }}</code>
        @endforeach
    </div>
    <a
        class="button button-primary auth-submit"
        href="{{ route('workspaces') }}"
        >Continue to workspaces</a
    >
    @include ('auth.logout-form')
@endsection
