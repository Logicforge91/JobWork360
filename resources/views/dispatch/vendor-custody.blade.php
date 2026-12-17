@extends('layouts.vendor')
@section('title','Material in transit and custody')
@section('description','Confirmed manufacturer ledger balances for your assigned dispatch allocations.')
@section('content')
<a href="{{ route('vendor.dispatches',$scope) }}">Back to incoming materials</a>@if(\App\Modules\Receipts\Application\ReceiptService::enabled()) · <a href="{{ route('vendor.returns.index',$scope) }}">Request return</a>@endif<section class="panel">@include('dispatch.custody-table')</section>
@endsection