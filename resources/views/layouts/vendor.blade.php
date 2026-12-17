<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
    @include('partials.favicon')
    <title>@yield('title') | JobWork360</title>
    <link rel="stylesheet" href="{{ asset('marketing/platform.css') }}"><link rel="stylesheet" href="{{ asset('marketing/vendor.css') }}"><link rel="stylesheet" href="{{ asset('marketing/jobs.css') }}"><link rel="stylesheet" href="{{ asset('marketing/app.css') }}">
    <script src="{{ asset('marketing/platform.js') }}" defer></script><script src="{{ asset('marketing/app.js') }}" defer></script>
</head>
<body>
@php($scope = [$workspace->slug, $workspace->vendor_id])
<a class="skip-link" href="#main">Skip to content</a>
<div class="shell"><aside class="sidebar" id="platform-nav">
    <a class="brand" href="{{ route('vendor.dashboard', $scope) }}"><span class="brand-mark">JW.</span><span>JobWork360<small>SUBCONTRACTOR</small></span></a>
    <nav aria-label="Vendor navigation"><p class="nav-label">OPERATIONS</p>
    @foreach(['dashboard'=>'Overview','jobs'=>'Assigned jobs','dispatches'=>'Incoming materials','notifications'=>'Notifications','profile'=>'Vendor profile'] as $key=>$label)
        <a href="{{ $key === 'notifications' && \App\Modules\Notifications\Application\NotificationCatalog::enabled() ? route('vendor.notify.inbox',$scope) : route('vendor.'.$key,$scope) }}" @if(request()->routeIs('vendor.'.$key) || ($key === 'notifications' && request()->routeIs('vendor.notify.*'))) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    @if(\App\Modules\Receipts\Application\ReceiptService::enabled())<a href="{{ route('vendor.returns.index',$scope) }}">Material returns</a>@endif
    @if(\App\Modules\Reconciliation\Application\ReconciliationService::enabled())<a href="{{ route('vendor.reconciliation',$scope) }}">Job material status</a>@endif
    @if(\App\Modules\Billing\Application\BillingService::enabled() && app(\App\Modules\Billing\Infrastructure\BillingRepository::class)->hasVendorGrant($workspace))<a href="{{ route('vendor.billing.index',$scope) }}">Invoices &amp; payments</a>@endif
    @if(\App\Modules\Settlement\Application\SettlementService::enabled() && app(\App\Modules\Billing\Infrastructure\BillingRepository::class)->hasVendorGrant($workspace))<a href="{{ route('vendor.settlement.index',$scope) }}">Financial statement</a>@endif
    @if(\App\Modules\Reporting\Application\ReportAccess::enabled() && \App\Modules\Reporting\Application\ReportCatalog::available('vendors'))<a href="{{ route('vendor.mis',$scope) }}">My delivery performance</a>@endif
    <p class="nav-label">ACCOUNT</p><a href="{{ route('workspaces') }}">Switch workspace</a><a href="{{ route('sessions.index') }}">My sessions</a></nav>
    <div class="sidebar-foot">{{ $workspace->display_name }}<small>For {{ $workspace->legal_name }}</small></div>
</aside><div class="workspace"><header class="topbar"><button type="button" class="nav-toggle" aria-expanded="false" aria-controls="platform-nav">Menu</button><span class="crumb">Vendor / @yield('title')</span><form method="post" action="{{ route('logout') }}">@csrf<button class="button subtle" type="submit">Sign out</button></form></header>
<main class="main" id="main"><div class="page-intro"><div><p class="eyebrow">{{ $workspace->display_name }}</p><h1>@yield('title')</h1><p class="muted">@yield('description')</p></div></div>
@if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')<footer class="footer">Development release · Receipt reports do not post inventory.</footer></main></div></div>
</body></html>
