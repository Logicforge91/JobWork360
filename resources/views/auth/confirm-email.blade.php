@extends('layouts.auth')
@section('title','Confirm email')
@section('heading','Confirm your email address')
@section('content')<p class="auth-subtitle">Confirm that this email belongs to your account: {{ auth()->user()->email }}</p><form action="{{ $action }}" method="POST" class="auth-form">@csrf<button class="button button-primary auth-submit">Verify email</button></form>@include('auth.logout-form')@endsection