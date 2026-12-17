@extends($isVendor?'layouts.vendor':'layouts.manufacturer')
@section('title','Vendor account')
@section('description',$party->display_name.' · '.$entity->legal_name.' · INR')
@section('content')
@include('settlement.nav')
<div class="job-kpis">
@foreach(['gross'=>'Approved invoice gross','credited'=>'Reducing notes','paid'=>'Allocated payments','outstanding'=>'Outstanding invoices','advance'=>'Available advance','netPosition'=>'Net payable position'] as $key=>$label)
<article class="panel"><span>{{ $label }}</span><h2>₹{{ $summary[$key] }}</h2></article>
@endforeach
</div>
<section class="panel"><h2>Accounts payable ageing</h2><p class="muted">Based on independently reviewed due dates, as of today; invoices with no approved schedule stay separate.</p>
<div class="job-kpis">@foreach(['not_scheduled'=>'Unscheduled','not_due'=>'Not overdue','1_30'=>'1–30 days','31_60'=>'31–60 days','61_90'=>'61–90 days','over_90'=>'Over 90 days'] as $b=>$label)<article class="panel"><span>{{ $label }}</span><h3>₹{{ $ageing[$b] }}</h3></article>@endforeach</div></section>
@if($can('fin-04.recordExternalPayment'))
<section class="panel"><h2>Propose external payment or advance</h2><p>Record already-executed payment evidence. A regular payment must allocate the full amount; a new advance must leave invoice rows blank. No funds are transferred by this application.</p>
<form class="job-form" method="post" action="{{ route('settlement.record',$args) }}">
@include('billing.fields')
<label>Record type<select name="kind"><option value="payment">Regular payment</option><option value="advance">Advance payment</option></select></label>
<label>External reference<input required name="external_ref" maxlength="120"></label><label>External payment date<input name="effective_on" type="date" value="{{ now()->toDateString() }}" required></label><label>Amount INR<input name="amount" required inputmode="decimal"></label>
@include('settlement.lines')
@include('billing.reason')
<button class="button primary">Propose record</button></form></section>
@endif
<section class="panel"><h2>Approved invoices</h2><div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Date</th><th>Approved gross</th><th>Notes</th><th>Allocated</th><th>Open</th><th>Due date</th><th>Ageing</th></tr></thead><tbody>
@forelse($invoices as $row)
<tr><td>@if($isVendor||$can('fin-01.getInvoice'))<a href="{{ route($isVendor?'vendor.billing.show':'billing.show',array_merge($scope,[$row['invoice']->id])) }}">{{ $row['invoice']->invoice_ref }}</a>@else{{ $row['invoice']->invoice_ref }}@endif</td><td>{{ $row['invoice']->invoice_date }}</td><td>{{ $row['balance']['gross'] }}</td><td>{{ $row['balance']['credited'] }}</td><td>{{ $row['balance']['paid'] }}</td><td>{{ $row['balance']['outstanding'] }}</td><td>{{ $row['schedule']?->due_on??'Not scheduled' }}</td><td>{{ str_replace('_',' ',$row['bucket']) }}</td></tr>
@empty<tr><td colspan="8">No approved invoices.</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel"><h2>Payment and advance register</h2><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Date</th><th>Type</th><th>Amount</th><th>Allocated before reversal</th><th>Available</th><th>Status</th><th>Reversal</th></tr></thead><tbody>
@forelse($cash as $c)
<tr><td>@if(!$isVendor)<a href="{{ route('settlement.payment',array_merge($args,[$c['payment']->id])) }}">{{ $c['payment']->external_ref }}</a>@else{{ $c['payment']->external_ref }}@endif</td><td>{{ $c['payment']->paid_on }}</td><td>{{ $c['kind'] }}</td><td>{{ $c['payment']->amount }}</td><td>{{ $c['allocated'] }}</td><td>{{ $c['available'] }}</td><td>{{ $c['reversal']?'Reversed':($c['meta']?->reconciliation_request_id?'Reconciled':'Posted') }}</td><td>@if($c['reversal']) @if(!$isVendor)<a href="{{ route('settlement.payment',array_merge($args,[$c['reversal']->id])) }}">{{ $c['reversal']->external_ref }}</a>@else{{ $c['reversal']->external_ref }}@endif @else — @endif</td></tr>
@empty<tr><td colspan="8">No posted payments.</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel"><h2>Vendor statement</h2><p class="muted">Current posted records by effective date, not a historical as-of report. Positive net position is payable; negative represents unapplied advance credit after invoices.</p><div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Increase AP</th><th>Decrease AP</th><th>Net position</th></tr></thead><tbody>
@foreach($entries as $e)<tr><td>{{ $e['date'] }}</td><td>{{ str_replace('_',' ',$e['type']) }}</td><td>{{ $e['ref'] }}</td><td>{{ $e['increase'] }}</td><td>{{ $e['decrease'] }}</td><td>{{ $e['running'] }}</td></tr>@endforeach
</tbody></table></div></section>
@endsection