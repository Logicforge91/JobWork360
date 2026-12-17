@extends ('layouts.platform')
@section ('title','Settings')
@section ('heading','Platform settings')
@section ('description','Read-only effective configuration. Deployment and privileged identity settings are managed through approved operations.')
@section ('content')
    <div class="dashboard-grid">
        <section class="panel">
            <h2>Security configuration</h2>
            <dl class="facts">
                <dt>Access</dt>
                <dd>Enabled</dd>
                <dt>Platform MFA</dt>
                <dd>Required</dd>
                <dt>Write freshness</dt>
                <dd>{{ config('platform.write_mfa_minutes') }} minutes</dd>
                <dt>Session maximum</dt>
                <dd>{{ config('access.session_hours') }} hours</dd>
                <dt>Secure cookie</dt>
                <dd>
                    {{ config('session.secure')?'Enabled':'Disabled (local development only)' }}
                </dd>
                <dt>Time zone</dt>
                <dd>{{ config('app.timezone') }}</dd>
            </dl>
        </section>
        <section class="panel">
            <h2>My effective permissions</h2>
            <ul class="grant-list">
                @foreach ($grants as $grant)
                    <li>{{ $grant }}</li>
                @endforeach
            </ul>
            <p class="muted">No operator can grant platform roles through this website. Privileged shell administration is audited separately.</p>
            <a href="{{ route('sessions.index') }}">Manage sessions →</a>
        </section>
    </div>
    <section class="panel">
        <h2>Deployment flags</h2>
        <dl class="facts">
            <dt>Public registration</dt>
            <dd>{{ config('access.registration')?'Enabled':'Disabled' }}</dd>
            <dt>Production billing</dt>
            <dd>Not implemented</dd>
            <dt>Tenant manufacturing actions</dt>
            <dd>Not implemented</dd>
        </dl>
    </section>
@endsection
