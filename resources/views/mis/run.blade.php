@extends('layouts.manufacturer')
@section('title','Scheduled report snapshot')
@section('description','Stored result at generation time; current authorization is required to read or export.')
@section('content')
@include('mis.nav')
@if($can('rpt-04.createExport')&&$can('rpt-04.downloadExport'))<div class="job-actions">@foreach(['csv'=>'CSV','xlsx'=>'Excel XLSX','pdf'=>'PDF'] as $format=>$label)<a class="button" href="{{ route('mis.runExport',[$workspace->slug,$runId,$format]) }}">Download {{ $label }}</a>@endforeach</div>@endif
@include('mis.table')
@endsection