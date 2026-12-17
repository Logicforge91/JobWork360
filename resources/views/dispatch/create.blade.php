@extends('layouts.manufacturer')
@section('title','Create material dispatch')
@section('description','Choose an accepted job and a warehouse at its manufacturing site.')
@section('content')
<a href="{{ route('dispatch.index',$workspace->slug) }}">Back to material dispatch</a>
<section class="panel"><form class="job-form" method="get" action="{{ route('dispatch.create',$workspace->slug) }}"><label>Accepted job<select name="job_id" required><option value="">Choose job</option>@foreach($jobs as $j)<option value="{{ $j->id }}" @selected((string)request('job_id')===(string)$j->id)>JW-{{ $j->id }} · Site {{ $j->site_id }} · Vendor {{ $j->vendor_id }}</option>@endforeach</select></label><button class="button">Select job</button></form></section>
@php($selected=$jobs->first(fn($j)=>(string)$j->id===(string)request('job_id')))
@if($selected)
<form class="panel job-form" method="post" action="{{ route('dispatch.store',$workspace->slug) }}">@include('dispatch.key')<input type="hidden" name="job_id" value="{{ $selected->id }}"><input type="hidden" name="job_version" value="{{ $selected->row_version }}">
<h2>Job JW-{{ $selected->id }}</h2><label>Issue warehouse<select name="warehouse_id" required><option value="">Select warehouse</option>@foreach($warehouses->where('site_id',$selected->site_id) as $wh)<option value="{{ $wh->id }}">{{ $wh->code }} · {{ $wh->name }}</option>@endforeach</select></label>
@include('dispatch.transport')<p class="muted">The draft does not issue stock. Add complete active reservations on the next screen.</p><button class="button">Create draft</button></form>
@else <p>Select an eligible job to begin. Vendor acceptance must be reviewed before material can leave the warehouse.</p>@endif
@endsection
