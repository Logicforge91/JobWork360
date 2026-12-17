@extends($isVendor?'layouts.vendor':'layouts.manufacturer')
@section('title','Vendor billing')
@section('description','Track eligible work, invoice approval and outstanding INR amounts.')
@section('content')
@include('billing.nav')
<div class="job-kpis">@foreach($counts as $s=>$n)<article class="panel"><span>{{ ucfirst($s) }}</span><h2>{{ $n }}</h2></article>@endforeach</div>
@if($can('fin-01.createInvoice')&&$can('fin-01.getInvoice'))
<section class="panel"><h2>Create invoice draft</h2><form class="job-form" method="post" action="{{ route($routeBase.'create',$billingScope) }}">@include('billing.fields')
<label>Closed job<select required name="job_id"><option value="">Select eligible job</option>@foreach($jobs as $j)<option value="{{ $j->id }}">JOB-{{ $j->id }}</option>@endforeach</select></label>
<label>Supplier invoice reference<input required maxlength="120" name="invoice_ref"></label><label>Invoice date<input name="invoice_date" type="date" value="{{ now()->toDateString() }}" required></label><button class="button primary">Create draft</button></form><p class="muted">Only the latest 100 eligible closed jobs are shown. A reviewed active tax configuration is required.</p></section>
@endif
<section class="panel"><div class="job-actions"><form class="job-form" method="get"><label>Status<select name="status"><option value="">All</option>@foreach(['draft','submitted','matched','disputed','approved','rejected','cancelled'] as $s)<option @selected(request('status')===$s) value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select></label><label>Invoice reference<input name="invoice_ref" value="{{ request('invoice_ref') }}"></label><button class="button">Filter</button></form><a class="button" href="{{ route($routeBase.'export',$billingScope) }}">Export scoped CSV</a></div>
<div class="table-wrap"><table><thead><tr><th>Reference</th><th>Date</th><th>Status</th><th>Gross INR</th><th>Outstanding INR</th><th></th></tr></thead><tbody>
@forelse($items as $i)<tr><td>{{ $i->invoice_ref }}</td><td>{{ $i->invoice_date }}</td><td>{{ ucfirst($i->status) }}</td><td>{{ $balances[$i->id]['gross'] }}</td><td>{{ $balances[$i->id]['outstanding'] }}</td><td>@if($can('fin-01.getInvoice'))<a href="{{ route($routeBase.'show',array_merge($billingScope,[$i->id])) }}">Open</a>@endif</td></tr>@empty<tr><td colspan="6">No invoices in your scope.</td></tr>@endforelse
</tbody></table></div>{{ $items->links() }}</section>
@endsection