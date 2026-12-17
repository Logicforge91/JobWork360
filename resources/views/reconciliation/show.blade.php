@extends('layouts.manufacturer')
@section('title','Reconciliation JOB-'.$job->id)
@section('description','Allocation-level accountability, discrepancy decisions and operational closure.')
@section('content')
@if($job->status==='closed'&&\App\Modules\Billing\Application\BillingService::enabled()&&\App\Modules\Jobs\Application\JobService::can($grants,'fin-02.listBillingEligibilities'))
<div class="job-actions"><a class="button primary" href="{{ route('billing.eligibilityJob',[$workspace->slug,$job->id]) }}">Review billing eligibility</a></div>
@endif

@php($scope=[$workspace->slug,$job->id])
@php($can=fn($p)=>\App\Modules\Jobs\Application\JobService::can($grants,$p))
@php($canAction=fn($action,$phase)=>collect(\App\Modules\Reconciliation\Application\ReconciliationService::permissions($action,$phase))->every(fn($p)=>$can($p)))
@php($open=in_array($job->status,['accepted','in_progress','partially_received','completed'],true))
@php($pendingClosure=$closures->contains('status','submitted'))
<nav class="vm-nav"><a href="{{ route('reconciliation.index',$workspace->slug) }}">Job register</a>@if($can('job-01.getJob'))<a href="{{ route('jobs.show',$scope) }}">Job detail</a>@endif @if($can('rcv-01.listReceipts'))<a href="{{ route('receipts.index',[$workspace->slug,'job_id'=>$job->id]) }}">Job receipts</a>@endif <a href="{{ route('reconciliation.export',$scope) }}">Export quantities CSV</a></nav>
<div class="job-kpis"><article class="panel"><span>Job status</span><h2>{{ str_replace('_',' ',$job->status) }}</h2></article><article class="panel"><span>Posted allocations</span><h2>{{ count($report['allocations']) }}</h2></article><article class="panel"><span>Unresolved cases</span><h2>{{ $cases->whereNotIn('status',['resolved','closed'])->count() }}</h2></article><article class="panel"><span>Closure readiness</span><h2>{{ $job->status==='closed'?'Closed':($report['blockers']?'Blocked':'Ready') }}</h2></article></div>
@if($job->status==='closed')<div class="notice success">Operational closure recorded {{ $job->closed_at }}. Financial settlement remains separate.</div>@elseif($report['blockers'])<section class="panel"><h2>Closure blockers</h2><ul>@foreach($report['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach</ul></section>@else<div class="notice success">No current closure blockers. Request independent review.</div>@endif
<section class="panel"><h2>Approved versus issued, by job line</h2><div class="table-wrap"><table><thead><tr><th>Line</th><th>Material</th><th>Unit</th><th>Approved</th><th>Issued</th><th>Remaining</th></tr></thead><tbody>@foreach($report['lines'] as $line)<tr><td>{{ $line['id'] }}</td><td>{{ $line['description'] }}</td><td>{{ $line['unit'] }}</td><td>{{ $line['planned'] }}</td><td>{{ $line['issued'] }}</td><td>{{ $line['gap'] }}</td></tr>@endforeach</tbody></table></div></section>
<section class="panel"><h2>Allocation material accountability</h2><p class="muted">Values use each allocation’s base unit. Do not sum different units. QC scrap is included in received quantities.</p>
<div class="table-wrap"><table><thead><tr><th>Allocation / lot</th><th>Issued</th><th>Transit</th><th>Vendor</th><th>Received</th><th>Pre-receipt terminal</th><th>QC hold</th><th>Accepted</th><th>QC rejected</th><th>Reject hold</th><th>Rework hold</th><th>QC scrap</th><th>Loss / vendor scrap</th><th>Issued gap</th></tr></thead><tbody>@forelse($report['allocations'] as $row)<tr><td>{{ $row['allocation_id'] }} · {{ $row['sku'] }}<br>{{ $row['lot'] }} / {{ $row['unit'] }}</td>@foreach(['issued','transit','vendor','received','pre_terminal','qc_hold','accepted','rejected','reject_hold','rework_hold','qc_scrap'] as $column)<td>{{ $row[$column] }}</td>@endforeach<td>{{ $row['process_loss'] }} / {{ $row['vendor_scrap'] }}</td><td>{{ $row['gaps']['issued_gap'] }}</td></tr>@empty<tr><td colspan="14">No posted allocations.</td></tr>@endforelse</tbody></table></div>
</section>
<section class="panel"><h2>Discrepancy register and resolution</h2>
@forelse($cases as $case)
<article class="panel"><h3>Case {{ $case->id }} · {{ str_replace('_',' ',$case->category) }}</h3><p>Allocation {{ $case->dispatch_allocation_id }} · Quantity {{ $case->quantity }} · {{ $case->status }}</p><p>{{ $case->reason }}</p>@if($case->resolution)<p>Resolution: {{ $case->resolution }}</p>@endif
@if($open&&$case->status==='open'&&!$pendingClosure&&!$actions->contains(fn($a)=>(string)$a->allocation_id===(string)$case->dispatch_allocation_id&&$a->status==='proposed'))
@foreach($case->category==='dispatch_shortage'?['shortage_loss'=>'Approve missing quantity as loss','shortage_found'=>'Confirm physically located material']:($case->category==='dispatch_overage'?['overage_confirm_expected'=>'Confirm only expected quantity']:[]) as $action=>$caption)
@if($canAction($action,'propose'))
@php($allocation=collect($report['allocations'])->firstWhere('allocation_id',(string)$case->dispatch_allocation_id))
@if($allocation)
<details><summary>{{ $caption }}</summary><form class="job-form" method="post" action="{{ route('reconciliation.propose',$scope) }}">@include('reconciliation.key')<input type="hidden" name="job_version" value="{{ $job->row_version }}"><input type="hidden" name="allocation_id" value="{{ $case->dispatch_allocation_id }}"><input type="hidden" name="discrepancy_id" value="{{ $case->id }}"><input type="hidden" name="action" value="{{ $action }}"><label>Quantity ({{ $allocation['unit'] }})<input name="quantity" value="{{ $action==='overage_confirm_expected'?$allocation['issued']:$case->quantity }}" readonly required></label>@include('reconciliation.reason')<button class="button primary">Propose resolution</button></form></details>
@endif
@endif
@endforeach
@endif
</article>
@empty<p>No discrepancy cases.</p>@endforelse
</section>
@if($open&&!$pendingClosure&&($canAction('process_loss','propose')||$canAction('vendor_scrap','propose')))
<section class="panel"><h2>Vendor-held material disposition</h2><p>Record verified process loss or terminal manufacturer scrap. No output material or inventory value is created. Complete or cancel outstanding return requests before proposing.</p>
<form class="job-form" method="post" action="{{ route('reconciliation.propose',$scope) }}">@include('reconciliation.key')<input type="hidden" name="job_version" value="{{ $job->row_version }}"><label>Allocation<select name="allocation_id" required><option value="">Choose confirmed custody</option>@foreach($report['allocations'] as $row)@if($row['vendor']!=='0.000000')<option value="{{ $row['allocation_id'] }}">{{ $row['allocation_id'] }} — {{ $row['vendor'] }} {{ $row['unit'] }} confirmed custody</option>@endif @endforeach</select></label><label>Action<select name="action">@if($canAction('process_loss','propose'))<option value="process_loss">Process loss</option>@endif @if($canAction('vendor_scrap','propose'))<option value="vendor_scrap">Vendor-held scrap</option>@endif</select></label><label>Base-unit quantity<input name="quantity" required inputmode="decimal"></label>@include('reconciliation.reason')<button class="button primary">Submit disposition proposal</button></form></section>
@endif
<section class="panel"><h2>Reconciliation review queue</h2>
@forelse($actions as $action)
<article class="panel"><h3>{{ str_replace('_',' ',ucfirst($action->action_code)) }} #{{ $action->id }}</h3><p>Allocation {{ $action->allocation_id }} · {{ $action->quantity }} · {{ $action->status }} · Maker {{ $action->created_by }}</p><p>{{ $action->reason }}</p>@if($action->review_reason)<p>Review: {{ $action->review_reason }}</p>@endif
@if($action->status==='proposed'&&$open)
@php($maker=(string)$action->created_by===(string)$workspace->membership_id)
@php($decisions=$maker?['withdraw'=>'Withdraw']:['approve'=>'Approve and post','reject'=>'Reject'])
@foreach($decisions as $decision=>$caption)
@if($canAction($action->action_code,$decision))
<form class="job-form" method="post" action="{{ route('reconciliation.review',array_merge($scope,[$action->id])) }}">@include('reconciliation.key')<input type="hidden" name="version" value="{{ $action->row_version }}"><input type="hidden" name="decision" value="{{ $decision }}">@include('reconciliation.reason')<button class="button {{ $decision==='approve'?'primary':'subtle' }}">{{ $caption }}</button></form>
@endif
@endforeach
@endif
</article>
@empty<p>No reconciliation proposals.</p>@endforelse
</section>
<section class="panel"><h2>Operational job closure</h2>
@if($open&&!$report['blockers']&&!$pendingClosure&&$can('rec-03.closeJob'))
<form class="job-form" method="post" action="{{ route('reconciliation.requestClosure',$scope) }}">@include('reconciliation.key')<input type="hidden" name="job_version" value="{{ $job->row_version }}"><input type="hidden" name="snapshot_hash" value="{{ $hash }}">@include('reconciliation.reason')<button class="button primary">Request closure</button></form>
@endif
@foreach($closures as $closure)
<article class="panel"><h3>Closure request #{{ $closure->id }}</h3><p>{{ $closure->status }} · Maker {{ $closure->created_by }} · Reviewer {{ $closure->reviewed_by??'—' }}</p><p>{{ $closure->reason }}</p>@if($closure->review_reason)<p>{{ $closure->review_reason }}</p>@endif
@if($open&&$closure->status==='submitted'&&$can('rec-03.closeJob'))
@foreach((string)$closure->created_by===(string)$workspace->membership_id?['withdraw'=>'Withdraw']:['approve'=>'Approve and close job','reject'=>'Reject closure'] as $decision=>$caption)
<form class="job-form" method="post" action="{{ route('reconciliation.reviewClosure',array_merge($scope,[$closure->id])) }}">@include('reconciliation.key')<input type="hidden" name="version" value="{{ $closure->row_version }}"><input type="hidden" name="decision" value="{{ $decision }}">@include('reconciliation.reason')<button class="button {{ $decision==='approve'?'primary':'subtle' }}">{{ $caption }}</button></form>
@endforeach
@endif
</article>
@endforeach
@if($lastClosure)<p>Immutable operational closure #{{ $lastClosure->id }} recorded {{ $lastClosure->snapshot_at }} by membership {{ $lastClosure->approved_by }}. <a href="{{ route('reconciliation.printClosure',array_merge($scope,[$lastClosure->id])) }}">Print closure record</a></p>@endif
</section>
@endsection