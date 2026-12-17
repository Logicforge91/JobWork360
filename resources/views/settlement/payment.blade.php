@extends('layouts.manufacturer')
@section('title','Payment '.$p->external_ref)
@section('description',$party->display_name.' · '.$entity->legal_name.' · INR')
@section('content')
@include('settlement.nav')
@php($paymentArgs=array_merge($args,[$p->id]))
@php($active=$p->reversal_of_id===null&&!$view['reversal']&&$view['meta'])
<div class="job-kpis"><article class="panel"><span>Payment amount</span><h2>₹{{ $p->amount }}</h2></article><article class="panel"><span>Available on original</span><h2>₹{{ $view['available'] }}</h2></article><article class="panel"><span>Record status</span><h2>{{ $p->reversal_of_id?'Reversal':($view['reversal']?'Reversed':'Posted') }}</h2></article></div>
<section class="panel"><h2>Original allocation history</h2><p>Reference {{ $view['payment']->external_ref }} · {{ $view['kind'] }}. @if($view['reversal']) Reversed by {{ $view['reversal']->external_ref }}. @endif</p><div class="table-wrap"><table><thead><tr><th>Invoice ID</th><th>Amount INR</th></tr></thead><tbody>@foreach($view['allocations'] as $a)<tr><td>{{ $a->invoice_id }}</td><td>{{ $a->amount }}</td></tr>@endforeach</tbody></table></div></section>
@if($active&&$view['kind']==='advance'&&\App\Modules\Billing\Application\DecimalMoney::cmp($view['available'],'0')>0&&$can('fin-04.allocatePayment'))
<section class="panel"><h2>Allocate available advance</h2><form class="job-form" method="post" action="{{ route('settlement.allocate',$paymentArgs) }}">@include('billing.fields')<label>Effective date<input name="effective_on" type="date" value="{{ now()->toDateString() }}" required></label>@include('settlement.lines')@include('billing.reason')<button class="button primary">Propose allocation</button></form></section>
@endif
@if($active&&$can('fin-04.reversePayment'))
<section class="panel"><h2>Propose full reversal</h2><p>Use only when an entire payment record was erroneous or the full external payment was unwound. All original allocations are reversed. Existing records stay unchanged.</p><form class="job-form" method="post" action="{{ route('settlement.reverse',$paymentArgs) }}">@include('billing.fields')<label>Unique reversal evidence reference<input name="external_ref" required maxlength="120"></label><label>Effective date<input name="effective_on" type="date" value="{{ now()->toDateString() }}" required></label>@include('billing.reason')<button class="button">Propose full reversal</button></form></section>
@endif
@if($meta&&!$meta->reconciliation_request_id&&$can('fin-06.proposeReconciliation'))
<section class="panel"><h2>External reconciliation evidence</h2><p>Enter a verified statement/reference in the reason. A separate checker confirms the evidence; no bank-feed automation.</p><form class="job-form" method="post" action="{{ route('settlement.reconcile',$paymentArgs) }}">@include('billing.fields')<label>Evidence date<input name="effective_on" type="date" value="{{ now()->toDateString() }}" required></label>@include('billing.reason')<button class="button">Propose reconciliation</button></form></section>
@elseif($meta?->reconciliation_request_id)<section class="panel"><h2>Reconciliation confirmed</h2><p>Approved evidence request #{{ $meta->reconciliation_request_id }}</p></section>@endif
@endsection