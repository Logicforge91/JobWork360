@extends('layouts.manufacturer')
@section('title','Compliance audit')
@section('description','Tenant-scoped document activity history.')
@section('content')<section class="panel"><h2>Document audit history</h2><div class="table-wrap"><table><thead><tr><th>Time</th><th>Action</th><th>Document</th><th>Reason</th></tr></thead><tbody>@forelse($items as $item)<tr><td>{{ $item->occurred_at }}</td><td>{{ $item->action_code }}</td><td>{{ $item->resource_id }}</td><td>{{ $item->reason ?: '—' }}</td></tr>@empty<tr><td colspan="4">No compliance activity recorded.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>@endsection
