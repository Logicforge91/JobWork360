@extends('layouts.vendor')
@section('title','Notification history')
@section('description','Delivery records associated with your own membership.')
@section('content')
@if(\App\Modules\Notifications\Application\NotificationCatalog::enabled())<a class="button" href="{{ route('vendor.notify.inbox',[$workspace->slug,$workspace->vendor_id]) }}">Open notification centre</a>@endif
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Channel</th><th>Status</th><th>Created</th><th>Delivered</th></tr></thead><tbody>@forelse($items as $item)<tr><td>{{ $item->channel }}</td><td>{{ $item->status }}</td><td>{{ $item->created_at }}</td><td>{{ $item->delivered_at ?? '—' }}</td></tr>@empty<tr><td colspan="4">No notifications available.</td></tr>@endforelse</tbody></table></div><div class="vendor-pagination">@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif<span>Page {{ $items->currentPage() }}</span>@if($items->hasMorePages())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</div><p class="muted">Legacy delivery register only; new managed notifications are shown in the Notification centre.</p></section>
@endsection
