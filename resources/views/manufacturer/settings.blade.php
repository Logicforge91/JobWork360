@extends ('layouts.manufacturer')
@section ('title','Workspace settings')
@section ('description','Read-only workspace and account settings. Organisation records are managed separately.')
@section ('content')
    <section class="panel">
        <dl class="mfg-details">
            <dt>Workspace</dt>
            <dd>{{ $workspace->legal_name }}</dd>
            <dt>Slug</dt>
            <dd>{{ $workspace->slug }}</dd>
            <dt>Account</dt>
            <dd>{{ auth()->user()->email }}</dd>
            <dt>Storage timezone</dt>
            <dd>UTC</dd>
            <dt>Access</dt>
            <dd>{{ $owner?'Workspace owner':'Workspace member' }}</dd>
            <dt>Effective permission codes</dt>
            <dd>{{ $grants->count() }} (includes planned operations)</dd>
        </dl>
        <div class="mfg-actions">
            <a class="button subtle" href="{{ route('sessions.index') }}"
                >Manage sessions</a
            ><a
                class="button subtle"
                href="{{ route('team.overview',$workspace->slug) }}"
                >Review access</a
            >
            @if ($owner)
                <a
                    class="button primary"
                    href="{{ route('manufacturer.company',$workspace->slug) }}"
                    >Company profile</a
                >
            @endif
        </div>
    </section>
@endsection
