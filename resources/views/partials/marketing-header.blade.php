<header class="site-header">
    <div class="header-inner container">
        <a
            class="brand"
            href="{{ route('home') }}"
            aria-label="JobWork360 homepage"
            ><img
                class="brand-mark"
                src="/logo-mark.svg"
                alt=""
                aria-hidden="true"
            /><span>JobWork<span class="brand-accent">360</span></span></a
        >
        <button
            class="menu-toggle"
            type="button"
            aria-expanded="false"
            aria-controls="main-nav"
            hidden
        >
            Menu ☰
        </button>
        <nav id="main-nav" class="site-nav" aria-label="Main navigation">
            <a
                href="{{ route('features') }}"
                @if (request()->routeIs('features*')) aria-current="page" @endif
                >Features</a
            >
            <a
                href="{{ route('workflow') }}"
                @if (request()->routeIs('workflow')) aria-current="page" @endif
                >Workflow</a
            >
            <a
                href="{{ route('industries') }}"
                @if (request()->routeIs('industries*')) aria-current="page" @endif
                >Industries</a
            >
            <a
                href="{{ route('pricing') }}"
                @if (request()->routeIs('pricing')) aria-current="page" @endif
                >Pricing</a
            >
            <a href="{{ route('about') }}">About</a
            ><a href="{{ route('contact') }}">Contact</a>
            <a class="mobile-demo" href="{{ route('demo') }}">Request demo</a>
        </nav>
        <div class="header-actions">
            <a class="text-link" href="{{ route('access') }}">Sign in</a
            ><a
                class="button button-primary header-cta"
                href="{{ route('demo') }}"
                >Request demo <span aria-hidden="true">→</span></a
            >
        </div>
    </div>
</header>
