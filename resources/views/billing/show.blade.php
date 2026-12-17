@extends($isVendor?'layouts.vendor':'layouts.manufacturer')
@section('title','Invoice '.$invoice->invoice_ref)
@section('description','JOB-'.$job->id.' · '.ucfirst($invoice->status).' · INR')
@section('content')
@include('billing.nav')
@php($args=array_merge($billingScope,[$invoice->id]))
@php($own=(string)$marker->created_by===(string)$workspace->membership_id)
@php($independent=!in_array((string)$workspace->membership_id,array_map('strval',[$marker->created_by,$marker->submitted_by,$marker->matched_by]),true))
<div class="job-kpis">@foreach($balance as $label=>$amount)<article class="panel"><span>{{ ucfirst($label) }} INR</span><h2>{{ $amount }}</h2></article>@endforeach</div>
<section class="panel"><h2>Invoice details</h2><p>{{ $party['vendor'] }} → {{ $party['entity'] }} · {{ $party['site'] }}</p><p>Invoice date {{ $invoice->invoice_date }} · Tax configuration {{ $tax['label'] }} v{{ $tax['version'] }} ({{ $tax['percent'] }}%)</p><a class="button" href="{{ route($routeBase.'printRecord',$args) }}">Print internal record</a>
<div class="table-wrap"><table><thead><tr><th>Line</th><th>Quantity</th><th>Rate INR</th><th>Net INR</th><th>Tax INR</th><th>Match</th><th></th></tr></thead><tbody>
@forelse($lines as $l)
@php($m=$matches->firstWhere('invoice_line_id',$l->id))
<tr><td>{{ $l->id }}</td><td>{{ $l->quantity }}</td><td>{{ $l->unit_rate }}</td><td>{{ $l->net_amount }}</td><td>{{ $l->tax_amount }}</td><td>{{ $m?->status??'Not matched' }} @if($m) (expected {{ $m->expected_amount }}) @endif</td><td>@if($invoice->status==='draft'&&$own&&$can('fin-01.updateInvoice'))<form method="post" action="{{ route($routeBase.'removeLine',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])<input type="hidden" name="line_id" value="{{ $l->id }}"><button class="button">Remove</button></form>@endif</td></tr>
@empty<tr><td colspan="7">No lines yet.</td></tr>@endforelse</tbody></table></div></section>
@if($invoice->status==='draft'&&$own&&$can('fin-01.updateInvoice'))
<section class="panel"><h2>Add eligible work</h2><form class="job-form" method="post" action="{{ route($routeBase.'addLine',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])
<label>Eligibility<select name="eligibility_id" required><option value="">Select source</option>@foreach($eligibles as $e)<option value="{{ $e['eligibility']->id }}">#{{ $e['eligibility']->id }} · {{ $e['eligibility']->billing_basis }} · available {{ $e['remaining']['quantity'] }} · rate {{ $e['eligibility']->unit_rate }}</option>@endforeach</select></label><label>Claimed quantity<input name="quantity" required inputmode="decimal"></label><label>Claimed unit rate INR<input name="unit_rate" required inputmode="decimal"></label><button class="button primary">Add line</button></form></section>
@endif
@if($own&&in_array($invoice->status,['draft','submitted','matched','disputed'],true))
<section class="panel"><h2>Submission</h2>
@if($invoice->status==='draft'&&$can('fin-01.submitInvoice'))<form class="job-form" method="post" action="{{ route($routeBase.'submit',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])@include('billing.reason')<button class="button primary">Submit invoice</button></form>@endif
@if($can('fin-01.updateInvoice'))<form class="job-form" method="post" action="{{ route($routeBase.'cancel',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])@include('billing.reason')<button class="button">Cancel invoice permanently</button></form>@endif</section>
@endif
@if(!$isVendor)
@if($invoice->status==='submitted'&&$can('fin-02.matchInvoice'))<section class="panel"><h2>Match frozen work and rates</h2><form class="job-form" method="post" action="{{ route('billing.matchInvoice',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])@include('billing.reason')<button class="button primary">Run match</button></form></section>@endif
@if($independent&&in_array($invoice->status,['submitted','matched','disputed'],true)&&($can('fin-03.approveInvoice')||$can('fin-03.rejectInvoice')))
<section class="panel"><h2>Independent invoice decision</h2><form class="job-form" method="post" action="{{ route('billing.reviewInvoice',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])@include('billing.reason')<label>Decision<select name="decision" required>@if($invoice->status==='matched'&&$can('fin-03.approveInvoice'))<option value="approve">Approve entire invoice</option>@endif @if($can('fin-03.rejectInvoice'))<option value="reject">Reject invoice</option>@endif</select></label><button class="button primary">Review invoice</button></form></section>
@endif
@if($invoice->status==='approved'&&$can('fin-03.postInvoiceCredit'))
<section class="panel"><h2>Propose reducing adjustment</h2><p>Both note types reduce the payable balance. No statutory document is issued here.</p><form class="job-form" method="post" action="{{ route('billing.proposeNote',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])
<label>Approved line<select name="approval_id" required>@foreach($approvals as $a)<option value="{{ $a->id }}">#{{ $a->id }} · net {{ $a->net_amount }} · tax {{ $a->tax_amount }}</option>@endforeach</select></label><label>Note type<select name="kind"><option value="vendor_credit">Vendor credit note</option><option value="manufacturer_debit">Manufacturer debit note</option></select></label><label>Reference<input name="reference" maxlength="120" required></label><label>Effective date<input name="effective_on" type="date" value="{{ now()->toDateString() }}" required></label><label>Net reduction INR<input name="net_amount" value="0.00" required></label><label>Tax reduction INR<input name="tax_amount" value="0.00" required></label>@include('billing.reason')<button class="button primary">Propose note</button></form></section>
@endif
@if($invoice->status==='approved'&&$can('fin-04.recordExternalPayment'))
<section class="panel"><h2>Record external payment</h2><p>Record verified payment evidence only. This does not initiate a bank transfer.</p><form class="job-form" method="post" action="{{ route('billing.proposePayment',$args) }}">@include('billing.fields',['version'=>$invoice->row_version])<label>External reference<input name="reference" maxlength="120" required></label><label>Payment date<input name="paid_on" type="date" value="{{ now()->toDateString() }}" required></label><label>Amount INR<input name="amount" required inputmode="decimal"></label>@include('billing.reason')<button class="button primary">Propose payment record</button></form></section>
@endif
@endif
<section class="panel"><h2>Adjustment notes</h2><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Type</th><th>Net</th><th>Tax</th><th>Status</th><th>Action</th></tr></thead><tbody>
@foreach($notes as $n)
@if(!$isVendor||$n->status==='approved')
<tr><td>{{ $n->reference }}</td><td>{{ str_replace('_',' ',$n->kind) }}</td><td>{{ $n->net_amount }}</td><td>{{ $n->tax_amount }}</td><td>{{ $n->status }}</td><td>
@if(!$isVendor&&$n->status==='proposed'&&(string)$n->created_by!==(string)$workspace->membership_id&&$can('fin-03.postInvoiceCredit'))
<form class="job-form" method="post" action="{{ route('billing.reviewNote',array_merge($args,[$n->id])) }}">@include('billing.fields',['version'=>$n->row_version])@include('billing.reason')<select aria-label="Decision" name="decision"><option value="approve">Approve</option><option value="reject">Reject</option></select><button class="button">Review</button></form>@endif</td></tr>
@endif
@endforeach
</tbody></table></div></section>
<section class="panel"><h2>External payment records</h2><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Date</th><th>Amount INR</th><th>Status</th><th>Action</th></tr></thead><tbody>
@foreach($payments as $p)
@if(!$isVendor||$p->status==='approved')
<tr><td>{{ $p->reference }}</td><td>{{ $p->paid_on }}</td><td>{{ $p->amount }}</td><td>{{ $p->status }}</td><td>
@if(!$isVendor&&$p->status==='proposed'&&(string)$p->created_by!==(string)$workspace->membership_id&&$can('fin-04.allocatePayment'))
<form class="job-form" method="post" action="{{ route('billing.reviewPayment',array_merge($args,[$p->id])) }}">@include('billing.fields',['version'=>$p->row_version])@include('billing.reason')<select aria-label="Decision" name="decision"><option value="approve">Approve</option><option value="reject">Reject</option></select><button class="button">Review record</button></form>@endif</td></tr>
@endif
@endforeach
</tbody></table></div></section>
@endsection