@extends('layouts.vendor')
@section('title','My delivery performance')
@section('description','Only your assigned, published jobs. Current status and approved due dates.')
@section('content')
<section class="panel"><form class="job-form" method="get"><div class="job-fields"><label>From<input type="date" name="from" required value="{{ $report['filters']['from'] }}"></label><label>To<input type="date" name="to" required value="{{ $report['filters']['to'] }}"></label></div><button class="button primary">Run scorecard</button></form></section>
@include('mis.table')
@endsection