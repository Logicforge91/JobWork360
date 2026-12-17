@extends('layouts.manufacturer')
@section('title','GST estimate')
@section('content')<section class="panel"><h2>Illustrative GST calculation</h2><p>Verify place of supply and tax classification independently before use.</p><dl>@foreach($result as $key=>$value)<dt>{{ strtoupper($key) }}</dt><dd>INR {{ $value }}</dd>@endforeach</dl><a href="{{ route('gst.index',$workspace->slug) }}">Back to GST register</a></section>@endsection
