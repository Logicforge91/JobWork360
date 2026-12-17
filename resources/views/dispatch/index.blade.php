@extends('layouts.manufacturer')
@section('title','Material dispatch')
@section('description','Allocate reserved lots, issue material to transit and reconcile vendor receipt reports.')
@section('content')
@php($can=fn($p)=>\App\Modules\Jobs\Application\JobService::can($grants,$p))
<div class="job-kpis">@foreach($counts as $state=>$count)<a class="panel" href="{{ route('dispatch.index',[$workspace->slug,'status'=>$state]) }}"><span>{{ ucfirst($state) }}</span><strong>{{ $count }}</strong></a>@endforeach</div>
<section class="panel">
<div class="vm-nav"><a href="{{ route('dispatch.custody',$workspace->slug) }}">Custody report</a>@if($can('dsp-01.createDispatch'))<a class="button" href="{{ route('dispatch.create',$workspace->slug) }}">Create dispatch</a>@endif</div>
<form method="get" class="vm-filter"><label>Dispatch ID<input name="id" value="{{ request('id') }}" placeholder="Scan DSP-ID or enter ID" ></label><label>Job ID<input name="job_id" value="{{ request('job_id') }}" inputmode="numeric"></label><label>Status<select name="status"><option value="">All statuses</option>@foreach(['draft','posted','cancelled'] as $state)<option value="{{ $state }}" @selected(request('status')===$state)>{{ ucfirst($state) }}</option>@endforeach</select></label><button class="button">Filter</button></form>
<div class="table-wrap"><table><thead><tr><th>Dispatch</th><th>Job</th><th>Warehouse</th><th>Status</th><th>Movement date</th><th>Reference</th></tr></thead><tbody>
@forelse($items as $d)<tr><td>@if($can('dsp-01.getDispatch'))<a href="{{ route('dispatch.show',[$workspace->slug,$d->id]) }}">DSP-{{ $d->id }}</a>@else DSP-{{ $d->id }}@endif</td><td>JW-{{ $d->job_id }}</td><td>{{ $d->warehouse_id }}</td><td><span class="job-status">{{ $d->status }}</span></td><td>{{ $d->movement_date??'—' }}</td><td>{{ $d->external_ref??'—' }}</td></tr>
@empty<tr><td colspan="6">No managed dispatches match your filters.</td></tr>@endforelse</tbody></table></div>@include('vendormaster.partials.pager')</section>
@endsection
