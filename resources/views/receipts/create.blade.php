@extends('layouts.manufacturer')
@section('title','Create material receipt')
@section('description','A draft does not move stock. Posting transfers material to inspection hold.')
@section('content')
<a href="{{ route('receipts.requests',$workspace->slug) }}">Return requests</a>
<section class="panel"><h2>RET-{{ $rr->id }}</h2><p>Requested: {{ $rr->quantity }} · Already posted: {{ $posted }} · Allocation {{ $rr->dispatch_allocation_id }}</p><form class="job-form" method="post" action="{{ route('receipts.store',$workspace->slug) }}">@include('receipts.key')<input type="hidden" name="request_id" value="{{ $rr->id }}"><label>Receiving warehouse<select name="warehouse_id" required><option value="">Select warehouse</option>@foreach($warehouses as $wh)<option value="{{ $wh->id }}">{{ $wh->name }}</option>@endforeach</select></label>@include('receipts.line-form')<button class="button primary">Save draft</button></form></section>
@endsection