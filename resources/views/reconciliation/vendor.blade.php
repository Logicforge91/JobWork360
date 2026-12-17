@extends('layouts.vendor')
@section('title','Job material status')
@section('description','Your assigned jobs and allocation-level outstanding confirmed custody.')
@section('content')
<nav class="vm-nav"><a href="{{ route('vendor.custody',$scope) }}">Custody quantities</a><a href="{{ route('vendor.returns.index',$scope) }}">Return requests</a></nav>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Job</th><th>Status</th><th>Positive custody allocation rows</th><th>Closed on</th></tr></thead><tbody>@forelse($items as $job)<tr><td><a href="{{ route('vendor.job',[$workspace->slug,$workspace->vendor_id,$job->id]) }}">JOB-{{ $job->id }}</a></td><td>{{ str_replace('_',' ',$job->status) }}</td><td>{{ $details[$job->id] }}</td><td>{{ $job->closed_at??'—' }}</td></tr>@empty<tr><td colspan="4">No assigned jobs.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection