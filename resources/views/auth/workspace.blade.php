@extends ('layouts.auth')
@section ('title','Workspace overview')
@section ('heading', $workspace->legal_name)
@section ('content')
    <div class="auth-status">
        Identity verified · MFA completed · Workspace permission granted
    </div>
    <p class="auth-subtitle">This is the access foundation, not the manufacturing dashboard. Operational modules and subscriptions remain disabled.</p>
    <h3>Authorised sites</h3>
    <div class="workspace-list">
        @forelse ($sites as $site)
            <div class="workspace-tile">
                <strong>{{ $site->name }}</strong
                ><small>{{ $site->code }}</small>
            </div>
        @empty
            <p>No active site grants.</p>
        @endforelse
    </div>
    <p class="auth-bottom"><a href="{{ route('workspaces') }}">Switch workspace</a> · <a href="{{ route('sessions.index') }}">Manage sessions</a></p>
    @include ('auth.logout-form')
@endsection
