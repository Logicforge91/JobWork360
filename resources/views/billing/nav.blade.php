<div class="job-actions">
@if($can('fin-01.listInvoices'))<a class="button" href="{{ route($routeBase.'index',$billingScope) }}">Invoice register</a>@endif
@if(!$isVendor&&$can('fin-02.listBillingEligibilities'))<a class="button" href="{{ route('billing.eligibility',$billingScope) }}">Billing eligibility</a>@endif
@if(!$isVendor&&$can('fin-05.listTaxRules'))<a class="button" href="{{ route('billing.taxes',$billingScope) }}">Tax configuration</a>@endif
@if(!$isVendor&&$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))<a class="button" href="{{ route('billing.grants',$billingScope) }}">Vendor billing access</a>@endif
</div>