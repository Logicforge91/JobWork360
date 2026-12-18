@extends ('layouts.auth')
@section ('title','Workspace overview')
@section ('heading', $workspace->legal_name)
@section ('content')
    <div class="auth-status">
        Identity verified · MFA completed · Workspace permission granted
    </div>
    <p class="auth-subtitle">Your verified workspace is ready. Choose an authorised site or continue to the available operational modules.</p>
    <h3>Authorised sites</h3>
    <div class="workspace-list">
        @forelse ($sites as $site)
            <div class="workspace-tile">
                <span
                    ><strong>{{ $site->name }}</strong
                    ><small>{{ $site->code }}</small></span
                >
            </div>
        @empty
            <p>No active site grants.</p>
        @endforelse
    </div>
    <p class="auth-bottom"><a href="{{ route('workspaces') }}">Switch workspace</a> · <a href="{{ route('sessions.index') }}">Manage sessions</a></p>
    @include ('auth.logout-form')
@endsection
