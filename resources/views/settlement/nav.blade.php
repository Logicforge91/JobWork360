<div class="job-actions">
<a class="button" href="{{ route($routeBase.'index',$scope) }}">Change account</a>
@if(isset($entity,$party))
<a class="button" href="{{ route($routeBase.'account',$args) }}">Account dashboard</a>
<a class="button" href="{{ route($routeBase.'export',$args) }}">Export statement</a>
@if(!$isVendor)
<a class="button" href="{{ route('settlement.requests',$args) }}">Approval queue</a>
<a class="button" href="{{ route('settlement.schedules',$args) }}">Payment schedules</a>
@endif
@endif
@if($isVendor||$can('fin-01.listInvoices'))<a class="button" href="{{ route($isVendor?'vendor.billing.index':'billing.index',$scope) }}">Invoice register</a>@endif
</div>