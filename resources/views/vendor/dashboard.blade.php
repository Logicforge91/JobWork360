@extends('layouts.vendor')
@section('title','Vendor dashboard')
@section('description','Assigned vendor records and authorised actions.')
@section('content')
<p>Portal role: {{ ucfirst($workspace->portal_role) }}</p>
<div class="metric-grid">@foreach($metrics as $name=>$value)<article class="metric"><span>{{ $name }}</span><strong>{{ $value }}</strong></article>@endforeach</div>
<section class="panel"><h2>Available modules</h2>@foreach(app(\App\Modules\Tenancy\Application\Services\DashboardNavigation::class)->vendor($workspace) as $entry)<p><a href="{{ $entry['url'] }}">{{ $entry['label'] }}</a></p>@endforeach</section>
@endsection
