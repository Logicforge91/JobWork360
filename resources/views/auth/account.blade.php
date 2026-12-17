@extends('layouts.auth')
@section('title', 'Account settings')
@section('heading', 'Account settings')
@section('content')
    <p class="auth-subtitle">Manage your identity and password. Workspace permissions are controlled separately by your organisation.</p>
    <div class="account-summary"><span class="workspace-icon">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small></div></div>
    <div class="account-divider"><span>Profile</span></div>
    <form method="POST" action="{{ route('account.profile') }}" class="auth-form">
        @csrf
        <label for="name">Display name</label><input id="name" name="name" value="{{ old('name', auth()->user()->name) }}" autocomplete="name" maxlength="160" required>
        <label for="account_email">Work email</label><input id="account_email" value="{{ auth()->user()->email }}" readonly aria-describedby="email-help"><small id="email-help">Email changes require a new verification flow.</small>
        <button class="button button-outline auth-submit">Save profile</button>
    </form>
    <div class="account-links"><a href="{{ route('sessions.index') }}"><strong>Active sessions</strong><small>Review and revoke sessions</small><span aria-hidden="true">&rarr;</span></a><a href="{{ route('workspaces') }}"><strong>Workspaces</strong><small>Choose a manufacturer or vendor workspace</small><span aria-hidden="true">&rarr;</span></a></div>
    <div class="account-divider"><span>Change password</span></div>
    <form method="POST" action="{{ route('account.password') }}" class="auth-form">
        @csrf
        <label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required maxlength="72">
        <label for="password">New password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><small>Use a unique password of at least 12 characters.</small>
        <label for="password_confirmation">Confirm new password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required maxlength="72">
        <button class="button button-primary auth-submit">Change password <span aria-hidden="true">&rarr;</span></button>
    </form>
    @include('auth.logout-form')
@endsection
