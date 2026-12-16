@extends('layouts.vendor')
@section('title','Job details')
@section('description','Approved revision and shared material lines.')
@section('content')
<section class="panel"><p>Job #{{ $job->id }} · {{ $job->status }}</p><p>Revision {{ $rev->revision_no }} · Due {{ $rev->due_date ?? 'Not specified' }}</p><div class="table-wrap"><table><thead><tr><th>Description</th><th>Quantity</th><th>Unit</th></tr></thead><tbody>@forelse($lines as $line)<tr><td>{{ $line->description_snapshot }}</td><td>{{ $line->quantity }}</td><td>{{ $line->unit }}</td></tr>@empty<tr><td colspan="3">No lines available.</td></tr>@endforelse</tbody></table></div><a href="{{ route('vendor.jobs',$scope) }}">Back to jobs</a></section>
@endsection
