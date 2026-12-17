<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex,nofollow" />
    <meta name="referrer" content="no-referrer" />
    <title>
        @yield ('title')
        | JobWork360
    </title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="apple-touch-icon" href="/favicon.svg" />
    <link rel="stylesheet" href="/marketing/home.css" />
    <link rel="stylesheet" href="/marketing/app.css" />
    <link rel="stylesheet" href="/marketing/auth.css?v=20261218-modern-2" />
    <script src="/marketing/app.js" defer></script>
</head>
<body class="auth-body auth-v2">
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="auth-header">
        <a class="brand" href="{{ route('home') }}"
            ><img
                class="brand-mark"
                src="/logo-mark.svg"
                alt=""
                aria-hidden="true"
            />JobWork360</a
        ><a class="auth-home" href="{{ route('home') }}">← Public website</a>
    </header>
    <main id="main" class="auth-shell">
        <aside class="auth-aside">
            <span class="auth-kicker">SECURE WORKSPACE ACCESS</span>
            <h1>Every material.<br />Every movement.<br />Accounted for.</h1>
            <p>One workspace for manufacturing and industrial subcontracting.</p>
            <div class="auth-steps">
                <span><b>01</b> Verify your identity</span
                ><span><b>02</b> Protect access with MFA</span
                ><span><b>03</b> Open an authorised workspace</span>
            </div>
            <small
                >Development preview · No live manufacturing
                transactions.</small
            >
        </aside>
        <section class="auth-main" aria-label="Account access">
            <div class="auth-panel">
                <div class="auth-eyebrow">JOBWORK360 / ACCOUNT</div>
                @if (request()->routeIs('login') || request()->routeIs('register'))
                    <div class="auth-tabs" role="tablist" aria-label="Account access">
                        <a href="{{ route('login') }}" class="{{ request()->routeIs('login') ? 'is-active' : '' }}" role="tab" aria-selected="{{ request()->routeIs('login') ? 'true' : 'false' }}">Login</a>
                        @if (config('access.registration'))
                            <a href="{{ route('register') }}" class="{{ request()->routeIs('register') ? 'is-active' : '' }}" role="tab" aria-selected="{{ request()->routeIs('register') ? 'true' : 'false' }}">Register</a>
                        @endif
                    </div>
                @endif
                <h2>@yield ('heading')</h2>
                @if (session('status'))
                    <div class="auth-status" role="status">
                        {{ session('status') }}
                    </div>
                @endif
                @if ($errors->any())
                    <div class="auth-errors" role="alert">
                        <strong>Review the following:</strong>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @yield ('content')
            </div>
        </section>
    </main>
    <footer class="auth-footer">
        <span>© {{ date('Y') }} JobWork360</span
        ><a href="{{ route('privacy') }}">Privacy notice</a
        ><a href="{{ route('contact') }}">Support enquiry</a>
    </footer>
</body>
</html>
