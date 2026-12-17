@extends('layouts.manufacturer')
@section('title','Approval inbox')
@section('description','Review pending maker-checker work from your authorized workspace.')
@section('content')
<section class="panel"><div class="panel-heading"><div><h2>Pending approvals</h2><p>Only records awaiting an independent checker are shown. Opening a record does not approve it.</p></div><span class="jw-status jw-status--warning">{{ $items->count() }} pending</span></div>
<div class="table-wrap"><table><thead><tr><th>Type</th><th>Reference</th><th>Status</th><th>Submitted</th><th>Review</th></tr></thead><tbody>@forelse($items as $item)<tr><td>{{ $item->type }}</td><td>{{ $item->reference }}</td><td><span class="jw-status jw-status--warning">{{ $item->status }}</span></td><td>{{ $item->created_at }}</td><td><a class="button" href="{{ $item->url }}">Open review</a></td></tr>@empty<tr><td colspan="5"><div class="jw-empty"><div><strong>Approval inbox is clear</strong><span>No pending maker-checker records are available.</span></div></div></td></tr>@endforelse</tbody></table></div></section>
@endsection
