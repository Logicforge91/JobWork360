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
    <link rel="stylesheet" href="/marketing/platform.css" />
    <link rel="stylesheet" href="/marketing/team.css" />
    <link rel="stylesheet" href="/marketing/app.css" />
    <script src="/marketing/app.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    <div class="shell">
        <aside class="sidebar" id="platform-nav">
            <a
                class="brand"
                href="{{ route('team.overview',$workspace->slug) }}"
                ><img class="brand-mark" src="/logo-mark.svg" alt="" /><span
                    >JobWork360<small>TENANT WORKSPACE</small></span
                ></a
            >
            <nav aria-label="Workspace navigation">
                <p class="nav-label">WORKSPACE</p>
                @if (config('manufacturer.enabled'))
                    <a
                        href="{{ route('manufacturer.dashboard',$workspace->slug) }}"
                        >Manufacturer dashboard</a
                    >
                @endif
                <a
                    href="{{ route('team.overview',$workspace->slug) }}"
                    @if (request()->routeIs('team.overview')) aria-current="page" @endif
                    >Overview</a
                >
                @if ($owner)
                    <p class="nav-label">TEAM ADMINISTRATION</p>
                    @foreach ([['roles.index','Roles & permissions','roles.*'],['members.index','Employees & sites','members.*'],['invitations.index','Invitations','invitations.*'],['audit','Access audit','audit']] as [$link,$label,$pattern])
                        <a
                            href="{{ route('team.'.$link,$workspace->slug) }}"
                            @if (request()->routeIs('team.'.$pattern)) aria-current="page" @endif
                            >{{ $label }}</a
                        >
                    @endforeach
                @endif
                <p class="nav-label">ACCOUNT</p>
                <a href="{{ route('workspaces') }}">Switch workspace</a
                ><a href="{{ route('sessions.index') }}">My sessions</a>
            </nav>
            <div class="sidebar-foot">
                {{ $workspace->legal_name }}<small>Tenant-scoped access</small>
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
                    >Workspace /
                    @yield ('title')
                </span>
                <div class="user">
                    <span class="user-name">{{ auth()->user()->name }}</span>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="button subtle" type="submit">
                            Sign out
                        </button>
                    </form>
                </div>
            </header>
            <main id="main" class="main">
                @include ('partials.layout-page-intro', ['eyebrow' => $workspace->legal_name])
                @if ($owner && time()-(int)session('mfa_verified_at',0)>config('team.write_mfa_minutes')*60)
                    <div class="notice">
                        Sign out and complete MFA again before changing access.
                    </div>
                @endif
                @yield ('content')
                <footer class="footer">
                    Development release · Manufacturing modules and subscription
                    enforcement pending
                </footer>
            </main>
        </div>
    </div>
</body>
</html>
