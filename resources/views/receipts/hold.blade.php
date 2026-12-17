@extends('layouts.manufacturer')
@section('title','QC hold balances')
@section('description','Positive physical balances in inspection, rejection and rework hold locations within assigned job sites.')
@section('content')
<a href="{{ route('receipts.index',$workspace->slug) }}">Receipt register</a>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Location</th><th>Bucket</th><th>Batch ID</th><th>Physical quantity</th></tr></thead><tbody>@forelse($items as $row)<tr><td>{{ $locations[$row->location_id]->code??$row->location_id }}</td><td>{{ $locations[$row->location_id]->bucket??'—' }}</td><td>{{ $row->batch_id }}</td><td>{{ $row->quantity }}</td></tr>@empty<tr><td colspan="4">No positive hold balances.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection