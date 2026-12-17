@extends('layouts.manufacturer')
@section('title','Material custody report')
@section('description','Allocation-level material still in transit or confirmed at the subcontractor.')
@section('content')
<a href="{{ route('dispatch.index',$workspace->slug) }}">Back to dispatch register</a>
<section class="panel"><form class="vm-filter" method="get"><label>Vendor ID<input name="vendor_id" inputmode="numeric" value="{{ request('vendor_id') }}"></label><label>Custody state<select name="bucket"><option value="">Both</option><option value="transit" @selected(request('bucket')==='transit')>Transit</option><option value="vendor" @selected(request('bucket')==='vendor')>Vendor custody</option></select></label><button class="button">Filter</button></form>@include('dispatch.custody-table')</section>
@endsection
