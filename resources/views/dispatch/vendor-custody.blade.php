@extends('layouts.vendor')
@section('title','Material in transit and custody')
@section('description','Confirmed manufacturer ledger balances for your assigned dispatch allocations.')
@section('content')
<a href="{{ route('vendor.dispatches',$scope) }}">Back to incoming materials</a><section class="panel">@include('dispatch.custody-table')</section>
@endsection
