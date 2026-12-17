<form method="POST" action="{{ route('logout') }}" class="auth-logout">
    @csrf
    <button type="submit" class="button button-outline">Sign out</button>
</form>
