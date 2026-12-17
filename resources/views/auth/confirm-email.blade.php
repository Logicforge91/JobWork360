@extends ('layouts.auth')
@section ('title','Confirm email')
@section ('heading','Confirm your email address')
@section ('content')
    <div
        data-copy-group
        style="position: relative; display: inline-block; max-width: 100%"
    >
        <p class="auth-subtitle">Confirm that this email belongs to your account:</p>
        <span
            data-email-value
            class="auth-email"
            style="
                display: inline-flex;
                align-items: center;
                gap: 8px;
                background: var(--paper);
                border: 1px solid var(--line);
                border-radius: 8px;
                padding: 0.75rem 1rem;
                font-size: 1rem;
                color: var(--navy);
                font-weight: 600;
                overflow-wrap: anywhere;
            "
            >{{ auth()->user()->email }}</span
        >
        <button
            type="button"
            data-copy-email
            data-email="{{ auth()->user()->email }}"
            aria-label="Copy email"
            class="copy-btn"
            style="
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 34px;
                height: 34px;
                border: none;
                background: white;
                border: 1px solid var(--line);
                border-radius: 6px;
                color: var(--blue);
                cursor: pointer;
                font-size: 0.9rem;
                line-height: 1;
            "
        >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="
                    display: block;
                ">
                <rect width="16" height="12" x="8" y="7" rx="2" ry="2" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2m-4 8v-2m4 4v-2" />
            </svg>
        </button>
        <span class="copy-tooltip" aria-hidden="true">Copied</span>
    </div>
    <form action="{{ $action }}" method="POST" class="auth-form">
        @csrf
        <button type="submit" class="button button-primary auth-submit">
            <span data-btn-text>Verify email</span>
            <span class="btn-spinner" style="display: none"></span>
        </button>
    </form>
    @include ('auth.logout-form')
@endsection
