@extends ('layouts.auth')
@section ('title','Your workspaces')
@section ('heading','Select a workspace')
@section ('content')
    <p class="auth-subtitle">Hello, {{ auth()->user()->name }}. Choose the workspace you are authorised to open.</p>
    <div class="security-callout"><strong>Access is protected</strong><span>Email verification, MFA and workspace permissions are checked before entry.</span></div>
    <div class="workspace-list">
        @if ($platformAccess ?? false)
            <a class="workspace-tile" href="{{ route('platform.dashboard') }}"
                ><span class="workspace-icon">PA</span
                ><span
                    ><strong>Platform administration</strong
                    ><small>Separate operator permissions</small></span
                ><span aria-hidden="true">→</span></a
            >
        @endif
        @forelse ($workspaces as $workspace)
            <a
                class="workspace-tile"
                href="{{ route('workspace.show',['tenantSlug'=>$workspace->slug]) }}"
                ><span
                    class="workspace-icon"
                    aria-hidden="true"
                    >{{ mb_strtoupper(mb_substr($workspace->legal_name,0,1)) }}</span
                ><span
                    ><strong>{{ $workspace->legal_name }}</strong
                    ><small>Manufacturer workspace</small></span
                ><span aria-hidden="true">→</span></a
            >
        @empty
            @if (empty($vendorWorkspaces) || $vendorWorkspaces->isEmpty())
                <div class="auth-status">
                    No manufacturer workspace is assigned.
                </div>
            @endif
        @endforelse
        @foreach ($vendorWorkspaces ?? [] as $v)
            <a
                class="workspace-tile"
                href="{{ route('vendor.dashboard',[$v->slug,$v->vendor_id]) }}"
                ><span class="workspace-icon">VW</span
                ><span
                    ><strong>{{ $v->display_name }}</strong
                    ><small>Subcontractor for {{ $v->legal_name }}</small></span
                ><span>→</span></a
            >
        @endforeach
    </div>
    <p class="auth-bottom"><a href="{{ route('sessions.index') }}">Manage active sessions</a></p>
    @include ('auth.logout-form')
@endsection
