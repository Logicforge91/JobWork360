@extends ('layouts.auth')
@section ('title','Sessions')
@section ('heading','Manage active sessions')
@section ('content')
    <p class="auth-subtitle">Revoke another session if you no longer recognise or use it.</p>
    <div class="workspace-list">
        @foreach ($sessions as $item)
            <div class="workspace-tile">
                <span
                    ><strong
                        >{{ $item->session_hash===$current ? 'Current session' : 'Session '.$item->id }}</strong
                    ><small>Created: {{ $item->created_at }} UTC</small
                    ><small>Expires: {{ $item->expires_at }} UTC</small></span
                >
                @if ($item->session_hash!==$current)
                    <form
                        method="POST"
                        action="{{ route('sessions.revoke',['id'=>$item->id]) }}"
                    >
                        @csrf
                        <button class="button button-outline">Revoke</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
    <p class="auth-bottom"><a href="{{ route('workspaces') }}">Back to workspaces</a></p>
    @include ('auth.logout-form')
@endsection
