@extends('layouts.manufacturer')
@section('title','Settlement request #'.$record->id)
@section('description',$party->display_name.' · '.$entity->legal_name)
@section('content')
@include('settlement.nav')
<section class="panel"><h2>{{ ucfirst($record->action) }} · {{ $record->status }}</h2><p>Amount INR {{ $record->amount }} · Effective date {{ $record->effective_on }} · Reference {{ $record->external_ref??'—' }}</p><p>Maker membership #{{ $record->created_by }} · {{ $record->reason }}</p>
@if($record->reviewed_by)<p>Checker #{{ $record->reviewed_by }} · {{ $record->review_reason }}</p>@endif
@if($record->target_payment_id)<a class="button" href="{{ route('settlement.payment',array_merge($args,[$record->target_payment_id])) }}">Target payment</a>@endif
@if($record->result_payment_id)<a class="button" href="{{ route('settlement.payment',array_merge($args,[$record->result_payment_id])) }}">Posted payment</a>@endif
<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Amount INR</th><th>Allocation ID</th></tr></thead><tbody>@foreach($lines as $l)<tr><td>{{ $l->invoice_id }}</td><td>{{ $l->amount }}</td><td>{{ $l->allocation_id??'Pending' }}</td></tr>@endforeach</tbody></table></div></section>
@php($permission=match($record->action){'record','allocate'=>'fin-04.allocatePayment','reverse'=>'fin-06.approveReversal','reconcile'=>'fin-06.approveReconciliation',default=>'not.allowed'})
@if($record->status==='proposed'&&(string)$record->created_by!==(string)$workspace->membership_id&&$can($permission))
<section class="panel"><h2>Independent review</h2><form class="job-form" method="post" action="{{ route('settlement.review',array_merge($args,[$record->id])) }}">@include('billing.fields',['version'=>$record->row_version])<label>Decision<select name="decision"><option value="approve">Approve</option><option value="reject">Reject</option></select></label>@include('billing.reason')<button class="button primary">Review request</button></form></section>
@endif
@endsection