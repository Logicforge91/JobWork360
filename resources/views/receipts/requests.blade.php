@extends('layouts.manufacturer')
@section('title','Vendor return requests')
@section('description','Review requested versus posted quantities before creating a receipt.')
@section('content')
@php($can=fn($p)=>\App\Modules\Jobs\Application\JobService::can($grants,$p))
<a href="{{ route('receipts.index',$workspace->slug) }}">Receipt register</a>
<section class="panel"><form method="get" class="job-form"><label>Status<select name="status"><option value="">All</option>@foreach(['submitted','partially_received','received','cancelled'] as $s)<option @selected(request('status')===$s)>{{ $s }}</option>@endforeach</select></label><button class="button primary">Filter</button></form><div class="table-wrap"><table><thead><tr><th>Request</th><th>Job / allocation</th><th>Requested</th><th>Posted</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($items as $rr)<tr><td>RET-{{ $rr->id }}<br>{{ $rr->note }}</td><td>{{ $rr->job_id }} / {{ $rr->dispatch_allocation_id }}</td><td>{{ $rr->quantity }}</td><td>{{ $posted[$rr->id] }}</td><td>{{ $rr->status }}</td><td>@if($can('rcv-01.createReceipt')&&in_array($rr->status,['submitted','partially_received']))<a href="{{ route('receipts.create',[$workspace->slug,$rr->id]) }}">Create receipt</a>@endif</td></tr>@empty<tr><td colspan="6">No return requests.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection