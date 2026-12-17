<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="robots" content="noindex,nofollow" />
    <title>Change could not be applied | JobWork360</title>
    <link rel="stylesheet" href="/marketing/home.css" />
    <link rel="stylesheet" href="/marketing/app.css" />
    <script src="/marketing/app.js" defer></script>
</head>
<body>
    <main class="main">
        <section class="panel">
            <p class="eyebrow">HTTP 409</p>
            <h1>Change could not be applied</h1>
            <p>A conflicting state, date range, or replayed request prevented this change. Reload the relevant record and review it before retrying.</p>
            @auth
                <a class="button primary" href="{{ route('workspaces') }}"
                    >Return to workspaces</a
                >
                <form
                    method="post"
                    action="{{ route('logout') }}"
                    class="stack"
                >
                    @csrf
                    <button class="button subtle" type="submit">
                        Sign out
                    </button>
                </form>
            @endauth
            <a href="{{ route('home') }}">Public website</a>
        </section>
    </main>
</body>
</html>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
    <link rel="apple-touch-icon" href="{{ asset('logo-mark.svg') }}" />
