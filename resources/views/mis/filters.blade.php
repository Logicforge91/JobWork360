@extends('layouts.manufacturer')
@section('title','Saved report filters')
@section('description','Private filters owned by your current tenant membership.')
@section('content')
@include('mis.nav')
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Name</th><th>Report</th><th>Last updated</th><th>Actions</th></tr></thead><tbody>@forelse($items as $i)<tr><td>{{ $i->name }}</td><td>{{ substr($i->report_code,4) }}</td><td>{{ $i->updated_at }}</td><td>@if($can('rpt-01.getSavedFilter')&&$can('rpt-01.runReport'))<a class="button" href="{{ route('mis.loadFilter',[$workspace->slug,$i->id]) }}">Open</a>@endif @if($can('rpt-01.updateSavedFilter'))<form method="post" action="{{ route('mis.deleteFilter',[$workspace->slug,$i->id]) }}">@include('billing.fields')<button class="button">Remove</button></form>@endif</td></tr>@empty<tr><td colspan="4">No saved filters.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection