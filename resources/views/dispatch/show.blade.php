@extends('layouts.manufacturer')
@section('title','Dispatch DSP-'.$d->id)
@section('description','Review allocated lots, posting, custody and vendor receipt exceptions.')
@section('content')
@php($can=fn($p)=>\App\Modules\Jobs\Application\JobService::can($grants,$p))
@php($scope=[$workspace->slug,$d->id])
<div class="vm-nav"><a href="{{ route('dispatch.index',$workspace->slug) }}">All dispatches</a>@if($can('job-01.getJob'))<a href="{{ route('jobs.show',[$workspace->slug,$job->id]) }}">Job JW-{{ $job->id }}</a>@endif @if($d->status==='posted'&&$can('dsp-02.getChallan'))<a class="button" href="{{ route('dispatch.challan',$scope) }}">Print challan</a>@endif @if($d->status==='posted'&&$can('dsp-02.downloadChallan'))<a href="{{ route('dispatch.download',$scope) }}">Download HTML challan</a>@endif</div>
<div class="job-kpis"><div class="panel"><span>Status</span><strong>{{ ucfirst($d->status) }}</strong></div><div class="panel"><span>Document reference</span><strong>{{ $number->display_no??'Not posted' }}</strong></div><div class="panel"><span>Allocations</span><strong>{{ $rows->count() }}</strong></div><div class="panel"><span>Movement date (UTC)</span><strong>{{ $d->movement_date??'—' }}</strong></div></div>
<section class="panel"><h2>Transport details</h2><p>Warehouse {{ $d->warehouse_id }} · Revision {{ $d->revision_id }}</p><p>{{ $transport['name']??'No transporter' }} · {{ $transport['vehicle']??'No vehicle' }} · Ref {{ $d->external_ref??'—' }}</p>
@if($d->status==='draft'&&$can('dsp-01.updateDispatch'))<form class="job-form" method="post" action="{{ route('dispatch.edit',$scope) }}">@include('dispatch.key') @include('dispatch.transport')<button class="button">Update transport</button></form>@endif</section>
<section class="panel"><h2>Batch allocations</h2><div class="table-wrap"><table><thead><tr><th>Allocation</th><th>Item / Lot</th><th>Reservation</th><th>Base quantity</th><th>Action</th></tr></thead><tbody>
@forelse($rows as $a)
@php($snapshot=json_decode($a->item_snapshot,true))
<tr><td>{{ $a->id }}</td><td>{{ $snapshot['sku']??'—' }} · {{ $snapshot['lot']??'—' }}</td><td>{{ $a->reservation_id }}</td><td>{{ $a->base_quantity }} · UOM {{ $a->uom_id }}</td><td>@if($d->status==='draft'&&$can('dsp-01.updateDispatch'))<form method="post" action="{{ route('dispatch.remove',$scope) }}">@include('dispatch.key')<input name="allocation_id" type="hidden" value="{{ $a->id }}"><button class="button subtle">Remove</button></form>@endif</td></tr>
@empty<tr><td colspan="5">No reservations allocated yet.</td></tr>@endforelse</tbody></table></div>
@if($d->status==='draft'&&$can('dsp-01.updateDispatch'))
<form class="job-form" method="post" action="{{ route('dispatch.allocate',$scope) }}">@include('dispatch.key')<label>Active reservation<select name="reservation_id" required><option value="">Select available reservation</option>@foreach($available as $res)<option value="{{ $res->id }}">#{{ $res->id }} · Line {{ $res->job_revision_line_id }} · Balance {{ $res->balance_id }} · Quantity {{ $res->quantity }}</option>@endforeach</select></label><button class="button">Allocate full reservation</button></form>
@endif</section>
@if($d->status==='draft')
<section class="panel"><h2>Dispatch workflow</h2>
@if($can('dsp-01.postDispatch')&&$rows->isNotEmpty())<form class="job-form" action="{{ route('dispatch.post',$scope) }}" method="post">@include('dispatch.key')<label>Posting reason<input name="reason" maxlength="500" required></label><label class="job-check"><input name="confirm" type="checkbox" value="1" required> Confirm actual physical issue. Posting consumes the reservations, debits warehouse stock and credits transit. It cannot be edited.</label><button class="button">Post material dispatch</button></form>@endif
@if($can('dsp-01.updateDispatch'))<details><summary>Cancel draft</summary><form class="job-form" method="post" action="{{ route('dispatch.cancel',$scope) }}">@include('dispatch.key')<label>Reason<input name="reason" maxlength="500" required></label><label class="job-check"><input type="checkbox" name="confirm" value="1" required> Confirm cancellation; reservations remain active</label><button class="button subtle">Cancel draft</button></form></details>@endif</section>
@endif
@if($d->status==='posted')
<section class="panel"><h2>Custody balances</h2><div class="table-wrap"><table><thead><tr><th>Allocation</th><th>Location ID</th><th>Lot ID</th><th>Base quantity</th></tr></thead><tbody>@foreach($custody as $c)<tr><td>{{ $c->dispatch_allocation_id }}</td><td>{{ $c->location_id }}</td><td>{{ $c->batch_id }}</td><td>{{ $c->base_quantity }}</td></tr>@endforeach</tbody></table></div></section>
@if($canReview||$can('dsp-03.listAcknowledgements'))<section class="panel"><h2>Vendor receipt reports</h2>
@forelse($reports as $report)<div class="job-event"><strong>Allocation {{ $report->dispatch_allocation_id }} · {{ $report->status }}</strong><p>Expected {{ $report->expected_qty }} / Reported {{ $report->reported_qty }}</p><p>{{ $report->reason }}</p>
@if($canReview&&$report->status==='pending_review')<form class="job-form" action="{{ route('dispatch.review',$scope) }}" method="post">@include('dispatch.key')<input type="hidden" name="report_id" value="{{ $report->id }}"><label>Review reason<input name="reason" maxlength="500" required></label><label class="job-check"><input name="confirm" type="checkbox" value="1" required> Confirm observed receipt; discrepancies are held open. Overage never creates extra inventory.</label><button class="button">Review and post confirmed receipt</button></form>@endif</div>
@empty<p>Waiting for vendor reports.</p>@endforelse
@if($can('dsp-03.listAcknowledgements'))<h3>Acknowledged quantities</h3>@forelse($acks as $ack)<p>Allocation {{ $ack->dispatch_allocation_id }} · Confirmed {{ $ack->confirmed_base_qty }} · {{ $ack->acknowledged_at }}</p>@empty<p>No confirmed acknowledgement.</p>@endforelse @endif
</section>@endif
@if($can('dsp-04.listDiscrepancys'))<section class="panel"><h2>Open discrepancies</h2>@forelse($discrepancies as $issue)<div class="job-event"><strong>{{ $issue->category }} · {{ $issue->quantity }} · {{ $issue->status }}</strong><p>{{ $issue->reason }} · Review due {{ $issue->due_at }}</p></div>@empty<p>No discrepancies recorded.</p>@endforelse</section>@endif
@endif
<section class="panel"><h2>Activity</h2>@forelse($timeline as $event)<div class="job-event"><strong>{{ $event->action_code }} · {{ $event->occurred_at }}</strong><p>{{ $event->reason }}</p></div>@empty<p>No activity.</p>@endforelse</section>
@endsection
