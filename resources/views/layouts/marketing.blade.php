<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta
        name="description"
        content="JobWork360 is a planned industrial subcontractor management platform for job orders, material traceability, quality and reconciliation."
    />
    <title>
        @yield ('title', 'JobWork360 | Industrial job-work management')
    </title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="apple-touch-icon" href="/favicon.svg" />
    <link rel="stylesheet" href="/marketing/home.css" />
    <link rel="stylesheet" href="/marketing/app.css" />
    <script src="/marketing/app.js" defer></script>
    <script type="module" src="/marketing/site.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    @include ('partials.marketing-header')
    <main id="main">@yield ('content')</main>
    @include ('partials.marketing-footer')
</body>
</html>
