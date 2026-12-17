<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="robots" content="noindex,nofollow" />
    <meta name="referrer" content="no-referrer" />
    <title>
        @yield ('title')
        | JobWork360 Platform
    </title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="apple-touch-icon" href="/favicon.svg" />
    <link rel="stylesheet" href="/marketing/platform.css" />
    <link rel="stylesheet" href="/marketing/app.css" />
    <script src="/marketing/app.js" defer></script>
</head>
<body class="platform-body">
    <a class="skip-link" href="#main">Skip to content</a>
    @php ($platformGrants = app(\App\Modules\Tenancy\Application\Services\PlatformAccess::class)->grants(auth()->id()))
    <div class="shell">
        <aside class="sidebar" id="platform-nav">
            <a class="brand" href="{{ route('platform.dashboard') }}"
                ><img class="brand-mark" src="/logo-mark.svg" alt="" /><span
                    >JobWork360<small>PLATFORM CONTROL</small></span
                ></a
            >
            <nav aria-label="Platform navigation">
                <p class="nav-label">WORKSPACE</p>
                @foreach ([['platform.dashboard','Overview','01','platform.dashboard'],['platform.tenants.index','Tenants','02','platform.tenants.*'],['platform.plans.index','Plans','03','platform.plans.*'],['platform.subscriptions.index','Subscriptions','04','platform.subscriptions.*'],['platform.reports','Reports','05','platform.reports']] as [$link,$label,$number,$pattern])
                    <a
                        @if (request()->routeIs($pattern)) aria-current="page" @endif
                        href="{{ route($link) }}"
                        ><span class="nav-number">{{ $number }}</span
                        >{{ $label }}</a
                    >
                @endforeach
                <p class="nav-label">GOVERNANCE</p>
                @if ($platformGrants->contains('audit.read'))
                    <a
                        href="{{ route('platform.audit') }}"
                        @if (request()->routeIs('platform.audit')) aria-current="page" @endif
                        ><span class="nav-number">06</span>Audit trail</a
                    >
                @endif
                <a
                    href="{{ route('platform.settings') }}"
                    @if (request()->routeIs('platform.settings')) aria-current="page" @endif
                    ><span class="nav-number">07</span>Settings</a
                ><a href="{{ route('sessions.index') }}"
                    ><span class="nav-number">08</span>My sessions</a
                ><a href="{{ route('workspaces') }}"
                    ><span class="nav-number">↗</span>Switch workspace</a
                >
            </nav>
            <div class="sidebar-foot">
                <span class="dot"></span> Operator workspace
                <small>Isolated from tenant operations</small>
            </div>
        </aside>
        <div class="workspace">
            <header class="topbar">
                <button
                    class="nav-toggle"
                    type="button"
                    aria-expanded="false"
                    aria-controls="platform-nav"
                >
                    Menu</button
                ><span class="crumb"
                    >Platform <span>/</span>
                    @yield ('title')
                </span>
                <div class="user">
                    <span
                        class="avatar"
                        >{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span
                    ><span class="user-name"
                        >{{ auth()->user()->name }}<small
                            >Platform operator</small
                        ></span
                    >
                    <form action="{{ route('logout') }}" method="post">
                        @csrf
                        <button class="button subtle" type="submit">
                            Sign out
                        </button>
                    </form>
                </div>
            </header>
            <main id="main" class="main">
                @include ('partials.layout-page-intro', ['eyebrow' => 'SAAS ADMINISTRATION'])
                @if (time()-(int)session('mfa_verified_at',0)>config('platform.write_mfa_minutes')*60)
                    <div class="notice">
                        Read access remains available. Sign out and sign in
                        again to perform administrative changes.
                    </div>
                @endif
                @yield ('content')
                <footer class="footer">
                    JobWork360 · Development control plane · UTC timestamps · No
                    payment processing
                </footer>
            </main>
        </div>
    </div>
</body>
</html>
