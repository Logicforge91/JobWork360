@extends('layouts.manufacturer')
@section('title','Eligibility for JOB-'.$job->id)
@section('description','Frozen rates, reconciliation quantities and approved source records.')
@section('content')
@include('billing.nav')
@if($can('rec-03.getJobReconciliation'))<div class="job-actions"><a class="button" href="{{ route('reconciliation.show',[$workspace->slug,$job->id]) }}">Job reconciliation</a></div>@endif
@foreach($lines as $l)
<section class="panel"><h2>{{ $l['description'] }} · line {{ $l['line_id'] }}</h2><p>Basis {{ $l['basis'] }} · rate {{ $l['unit_rate'] }} INR · issued {{ $l['issued'] }} · received {{ $l['received'] }} · accepted {{ $l['accepted'] }} · ceiling {{ $l['max_qty'] }}</p>
@if($can('fin-02.matchInvoice')&&!$sources->where('line_id',$l['line_id'])->whereIn('status',['generated','proposed'])->count())
<form class="job-form" method="post" action="{{ route('billing.proposeSource',[$workspace->slug,$job->id]) }}">@include('billing.fields')<input type="hidden" name="line_id" value="{{ $l['line_id'] }}">@if($l['basis']==='processed')<label>Independently evidenced processed quantity<input name="quantity" required inputmode="decimal"></label>@endif @include('billing.reason')<button class="button primary">{{ $l['basis']==='processed'?'Propose processed source':'Generate eligibility' }}</button></form>
@endif
@foreach($sources->where('line_id',$l['line_id']) as $s)<p>Source #{{ $s->id }} · {{ $s->quantity }} · {{ $s->status }}</p><p>{{ $s->reason }}</p>
@if($s->status==='proposed'&&(string)$s->created_by!==(string)$workspace->membership_id&&$can('fin-03.approveInvoice'))<form class="job-form" method="post" action="{{ route('billing.reviewSource',[$workspace->slug,$job->id,$s->id]) }}">@include('billing.fields',['version'=>$s->row_version])@include('billing.reason')<select aria-label="Decision" name="decision"><option value="approve">Approve</option><option value="reject">Reject</option></select><button class="button">Review source</button></form>@endif
@endforeach</section>
@endforeach
<section class="panel"><h2>Available eligibility</h2><div class="table-wrap"><table><thead><tr><th>ID</th><th>Original quantity</th><th>Available quantity</th><th>Available net INR</th></tr></thead><tbody>@foreach($eligibles as $e)<tr><td>{{ $e['eligibility']->id }}</td><td>{{ $e['eligibility']->quantity }}</td><td>{{ $e['remaining']['quantity'] }}</td><td>{{ $e['remaining']['amount'] }}</td></tr>@endforeach</tbody></table></div></section>
@endsection