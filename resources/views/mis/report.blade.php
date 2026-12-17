@extends('layouts.manufacturer')
@section('title',$info[0])
@section('description','Run a report for one authorized manufacturing site.')
@section('content')
@include('mis.nav')
<section class="panel"><form class="job-form" method="get" action="{{ route('mis.report',[$workspace->slug,$code]) }}">
<div class="job-fields"><label>Site<select name="site_id" required><option value="">Choose site</option>@foreach($sites as $s)<option value="{{ $s->id }}" @selected((string)($f['site_id']??'')===(string)$s->id)>{{ $s->name }}</option>@endforeach</select></label>
@if($info[3]&&!empty($f['site_id']))
<label>Vendor (optional)<select name="vendor_id"><option value="">All vendors at site</option>@foreach($vendors as $v)<option value="{{ $v->id }}" @selected((string)($f['vendor_id']??'')===(string)$v->id)>{{ $v->display_name }}</option>@endforeach</select></label>
@endif
@if($info[2])<label>From UTC<input type="date" name="from" value="{{ $f['from']??now()->subDays(29)->toDateString() }}" required></label><label>To UTC<input type="date" name="to" value="{{ $f['to']??now()->toDateString() }}" required></label>@endif
</div><button class="button primary">Run report</button></form><p class="muted">For a different site, clear the vendor filter first. Reports are limited to 500 source/table rows, not silently truncated.</p></section>
@if($report)
<div class="job-actions">
@if($can('rpt-04.createExport')&&$can('rpt-04.downloadExport'))@foreach(['csv'=>'CSV','xlsx'=>'Excel XLSX','pdf'=>'PDF'] as $format=>$label)<a class="button" href="{{ route('mis.export',['tenantSlug'=>$workspace->slug,'code'=>$code,'format'=>$format]+$report['filters']) }}">Download {{ $label }}</a>@endforeach @endif
@if($code==='margin'&&$can('rpt-05.finance'))<a class="button" href="{{ route('mis.costs',['tenantSlug'=>$workspace->slug,'site_id'=>$report['filters']['site_id']]) }}">Manage estimates</a>@endif
</div>
@include('mis.table')
@if($can('rpt-01.createSavedFilter'))
<section class="panel"><h2>Save private filter</h2><form class="job-form" method="post" action="{{ route('mis.saveFilter',[$workspace->slug,$code]) }}">@include('billing.fields')@foreach($report['filters'] as $key=>$v)<input type="hidden" name="{{ $key }}" value="{{ $v }}">@endforeach<label>Filter name<input name="name" required maxlength="120"></label><button class="button">Save filter</button></form></section>
@endif
@if($can('rpt-05.manageSchedules'))
<section class="panel"><h2>Schedule a private report</h2><p>Daily or weekly in-app snapshots. Cohort reports roll over the selected number of days. No email delivery. @if(!config('mis.scheduler_enabled')) Scheduler currently disabled. @endif</p><form class="job-form" method="post" action="{{ route('mis.createSchedule',[$workspace->slug,$code]) }}">@include('billing.fields')@foreach($report['filters'] as $key=>$v)<input type="hidden" name="{{ $key }}" value="{{ $v }}">@endforeach<label>Name<input name="name" required maxlength="120"></label><label>Frequency<select name="cadence"><option value="daily">Daily</option><option value="weekly">Weekly</option></select></label><label>Rolling lookback days (ignored for current snapshots)<input type="number" name="lookback_days" min="1" max="366" value="30" required></label><button class="button">Create schedule</button></form></section>
@endif
@endif
@endsection