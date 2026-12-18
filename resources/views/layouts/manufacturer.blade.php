<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>@yield('title') | JobWork360</title><link rel="stylesheet" href="/marketing/platform.css"><link rel="stylesheet" href="/marketing/team.css"><link rel="stylesheet" href="/marketing/manufacturer.css"><link rel="stylesheet" href="/marketing/vendor.css"><link rel="stylesheet" href="/marketing/vendormaster.css"><link rel="stylesheet" href="/marketing/jobs.css"><script src="/marketing/platform.js" defer></script></head><body><a class="skip-link" href="#main">Skip to content</a>
@php($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
<div class="shell"><aside class="sidebar" id="platform-nav"><a class="brand" href="{{ route('manufacturer.dashboard',$workspace->slug) }}"><span class="brand-mark">JW.</span><span>JobWork360<small>MANUFACTURER</small></span></a><nav aria-label="Manufacturer navigation"><p class="nav-label">OPERATIONS</p>
@foreach([['dashboard','Overview'],['sites','Manufacturing sites'],['warehouses','Warehouses']] as [$link,$label])<a href="{{ route('manufacturer.'.$link,$workspace->slug) }}" @if(request()->routeIs('manufacturer.'.$link)) aria-current="page" @endif>{{ $label }}</a>@endforeach
@if(config('integrations.enabled')&&$grants->contains('tenant.api-01.manage'))<a href="{{ route('integrations.index',$workspace->slug) }}">API integrations</a>@endif
@if(config('gst.enabled')&&($owner||$grants->contains('tenant.gst-01.view')))<a href="{{ route('gst.index',$workspace->slug) }}">GST preparation</a>@endif
@if(config('documents.enabled')&&($owner||$grants->contains('tenant.doc-01.view')))<a href="{{ route('compliance.index',$workspace->slug) }}">Compliance documents</a>@endif
@if(\App\Modules\Notifications\Application\NotificationCatalog::enabled())
@if($owner||$grants->contains('tenant.rpt-02.listMyNotifications'))<a href="{{ route('notify.inbox',$workspace->slug) }}" @if(request()->routeIs('notify.inbox')) aria-current="page" @endif>Notifications</a>@endif
@if($owner||$grants->contains('tenant.rpt-02.listReminders'))<a href="{{ route('notify.rules',$workspace->slug) }}" @if(request()->routeIs('notify.rules')) aria-current="page" @endif>Automation rules</a>@endif
@if($owner||$grants->contains('tenant.rpt-06.manageTemplates'))<a href="{{ route('notify.templates',$workspace->slug) }}" @if(request()->routeIs('notify.templates')) aria-current="page" @endif>Notification templates</a>@endif
@if($owner||$grants->contains('tenant.rpt-02.listNotificationDeliveries'))<a href="{{ route('notify.deliveries',$workspace->slug) }}" @if(request()->routeIs('notify.deliveries')) aria-current="page" @endif>Delivery history</a>@endif
@elseif($grants->contains('tenant.rpt-02.listMyNotifications'))<a href="{{ route('manufacturer.notifications',$workspace->slug) }}" @if(request()->routeIs('manufacturer.notifications')) aria-current="page" @endif>Notifications</a>@endif
@if(\App\Modules\Jobs\Application\JobService::enabled()&&($owner||$grants->contains('tenant.job-01.listJobs')))
<a href="{{ route('jobs.index',$workspace->slug) }}" @if(request()->routeIs('jobs.*')) aria-current="page" @endif>Job orders</a>
@endif
@if(\App\Modules\Dispatch\Application\DispatchService::enabled()&&($owner||$grants->contains('tenant.dsp-01.listDispatchs')))
<a href="{{ route('dispatch.index',$workspace->slug) }}" @if(request()->routeIs('dispatch.*')) aria-current="page" @endif>Material dispatch</a>
@endif
@if(\App\Modules\Receipts\Application\ReceiptService::enabled())
@foreach(['index'=>['rcv-01.listReceipts','Material receipts & QC'],'requests'=>['job-04.listReturnRequests','Return requests'],'templates'=>['qc-01.listQcTemplates','QC templates'],'hold'=>['rcv-03.listInspectionHold','QC hold balances']] as $route=>[$permission,$label])
@if($owner||$grants->contains('tenant.'.$permission))<a href="{{ route('receipts.'.$route,$workspace->slug) }}" @if(request()->routeIs('receipts.'.$route)) aria-current="page" @endif>{{ $label }}</a>@endif
@endforeach
@endif
@if(\App\Modules\Reconciliation\Application\ReconciliationService::enabled()&&($owner||$grants->contains('tenant.rec-03.getJobReconciliation')))
<a href="{{ route('reconciliation.index',$workspace->slug) }}" @if(request()->routeIs('reconciliation.*')) aria-current="page" @endif>Material reconciliation</a>
@endif
@if(\App\Modules\Billing\Application\BillingService::enabled())
<p class="nav-label">FINANCE</p>
@foreach(['index'=>['fin-01.listInvoices','Vendor billing'],'eligibility'=>['fin-02.listBillingEligibilities','Billing eligibility'],'taxes'=>['fin-05.listTaxRules','Tax configuration']] as $route=>[$permission,$label])
@if($owner||$grants->contains('tenant.'.$permission))<a href="{{ route('billing.'.$route,$workspace->slug) }}" @if(request()->routeIs('billing.'.$route)) aria-current="page" @endif>{{ $label }}</a>@endif
@endforeach
@if($owner)<a href="{{ route('billing.grants',$workspace->slug) }}">Vendor billing access</a>@endif
@endif
@if(\App\Modules\Settlement\Application\SettlementService::enabled()&&($owner||$grants->contains('tenant.fin-06.listSettlements')))
<a href="{{ route('settlement.index',$workspace->slug) }}" @if(request()->routeIs('settlement.*')) aria-current="page" @endif>Financial settlement</a>
@endif
@if(\App\Modules\Reporting\Application\ReportAccess::enabled()&&($owner||$grants->contains('tenant.rpt-01.getDashboard')))
<a href="{{ route('mis.index',$workspace->slug) }}" @if(request()->routeIs('mis.*')) aria-current="page" @endif>MIS &amp; Analytics</a>
@endif
@if(config('inventory.enabled'))
<p class="nav-label">INVENTORY</p>
@foreach(['index'=>['mas-02.listItems','Material master'],'units'=>['mas-02.listUnits','Units of measure'],'batches'=>['mas-02.listBatchs','Batches'],'conversions'=>['mas-02.listItemUnits','Conversions'],'locations'=>['mas-02.listStockLocations','Stock locations'],'balances'=>['mas-02.listStockBalances','Inventory balances'],'ledger'=>['rcv-04.listStockMovements','Stock ledger'],'low'=>['mas-02.listStockBalances','Low stock'],'postForm'=>['mas-02.postOpeningStock','Post stock']] as $route=>[$permission,$label])
@if($owner||$grants->contains('tenant.'.$permission))<a href="{{ route('inventory.'.$route,$workspace->slug) }}" @if(request()->routeIs('inventory.'.$route)) aria-current="page" @endif>{{ $label }}</a>@endif
@endforeach
@endif
@if(config('vendormaster.enabled'))
@foreach(['index'=>['mas-01.listVendors','Vendor directory'],'processes'=>['mas-01.listProcesss','Process catalogue'],'import'=>['mas-01.createVendor','Vendor CSV import']] as $route=>[$permission,$label])
@if($owner||$grants->contains('tenant.'.$permission))<a href="{{ route('vendormaster.'.$route,$workspace->slug) }}" @if(request()->routeIs('vendormaster.'.$route)) aria-current="page" @endif>{{ $label }}</a>@endif
@endforeach
@if($owner)<a href="{{ route('vendormaster.audit',$workspace->slug) }}">Vendor audit</a>@endif
@endif
@if($owner)<p class="nav-label">ADMINISTRATION</p>@if(config('vendorportal.enabled'))<a href="{{ route('vendoradmin.index',$workspace->slug) }}" @if(request()->routeIs('vendoradmin.*')) aria-current="page" @endif>Vendor onboarding</a>@endif<a href="{{ route('manufacturer.company',$workspace->slug) }}" @if(request()->routeIs('manufacturer.company')) aria-current="page" @endif>Company profile</a><a href="{{ route('team.roles.index',$workspace->slug) }}">Roles & permissions</a><a href="{{ route('team.members.index',$workspace->slug) }}">Employees</a><a href="{{ route('team.invitations.index',$workspace->slug) }}">Invitations</a>@endif
<p class="nav-label">ACCOUNT</p><a href="{{ route('manufacturer.settings',$workspace->slug) }}" @if(request()->routeIs('manufacturer.settings')) aria-current="page" @endif>Settings</a><a href="{{ route('team.overview',$workspace->slug) }}">My access</a><a href="{{ route('workspaces') }}">Switch workspace</a><a href="{{ route('sessions.index') }}">My sessions</a></nav><div class="sidebar-foot">{{ $workspace->legal_name }}<small>Tenant-scoped access</small></div></aside><div class="workspace"><header class="topbar"><button class="nav-toggle" type="button" aria-expanded="false" aria-controls="platform-nav">Menu</button><span class="crumb">Workspace / @yield('title')</span><div class="user"><span class="user-name">{{ auth()->user()->name }}</span><form method="post" action="{{ route('logout') }}">@csrf<button class="button subtle" type="submit">Sign out</button></form></div></header><main id="main" class="main"><div class="page-intro"><div><p class="eyebrow">{{ $workspace->legal_name }}</p><h1>@yield('title')</h1><p class="muted">@yield('description')</p></div>@yield('actions')</div>@if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif @if($owner && time()-(int)session('mfa_verified_at',0)>config('manufacturer.write_mfa_minutes')*60)<div class="notice">Sign out and complete MFA again before changing company settings.</div>@endif @yield('content')<footer class="footer">Development release · Runtime validation pending</footer></main></div></div></body></html>
