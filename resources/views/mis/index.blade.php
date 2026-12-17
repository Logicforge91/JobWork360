@extends('layouts.manufacturer')
@section('title','MIS & Analytics')
@section('description','Current operational and financial reporting scoped to your assigned manufacturing sites.')
@section('content')
@include('mis.nav')
<section class="panel"><h2>Available sites</h2><p>@forelse($sites as $s){{ $s->name }}{{ !$loop->last?' · ':'' }}@empty No assigned active sites. @endforelse</p></section>
<div class="job-kpis">
@forelse($catalog as $code=>$info)
<a class="panel" href="{{ route('mis.report',[$workspace->slug,$code]) }}"><strong>{{ $info[0] }}</strong><span class="muted">{{ $info[2]?'Date cohort · current state':'Current snapshot' }}</span><span>Open report →</span></a>
@empty<article class="panel">No report datasets are currently available for your role.</article>@endforelse
</div>
@endsection