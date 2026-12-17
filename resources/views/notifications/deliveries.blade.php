@extends('layouts.manufacturer')
@section('title','Notification delivery history')
@section('description','Site-scoped delivery metadata. Recipient addresses and message content stay private.')
@section('content')
@include('notifications.nav')
<section class="panel"><form method="get" class="job-form" action="{{ route('notify.deliveries',$scope) }}">
<div class="job-fields"><label>Site<select name="site_id" required><option value="">Choose site</option>@foreach($sites as $s)<option value="{{ $s->id }}" @selected((string)($f['site_id']??'')===(string)$s->id)>{{ $s->name }}</option>@endforeach</select></label>
<label>Status<select name="status"><option value="">All statuses</option>@foreach(['queued','sending','delivered','uncertain','suppressed'] as $state)<option value="{{ $state }}" @selected(($f['status']??'')===$state)>{{ ucfirst($state) }}</option>@endforeach</select></label></div>
<button class="button primary">Filter</button></form></section>
@if($items)
<section class="panel"><h2>Delivery records</h2><p>Delivered email means the transport returned acceptance, not that the recipient opened or received it. An uncertain send is never automatically retried.</p>
<div class="table-wrap"><table><thead><tr><th>ID</th><th>Channel</th><th>Status</th><th>Attempts</th><th>Created UTC</th><th>Delivered UTC</th><th>Retry</th></tr></thead><tbody>
@forelse($items as $item)<tr><td>{{ $item->id }}</td><td>{{ $item->channel }}</td><td>{{ $item->status }} {{ $item->last_error??'' }}</td><td>{{ $item->attempts }}</td><td>{{ $item->created_at }}</td><td>{{ $item->delivered_at??'—' }}</td><td>
@if($can('rpt-02.retryNotification')&&$item->channel==='email'&&$item->status==='uncertain'&&$item->attempts<config('notifications.max_email_attempts'))
<form class="job-form" method="post" action="{{ route('notify.retry',array_merge($scope,[$item->id])) }}">@include('billing.fields')
<input type="hidden" name="attempts" value="{{ $item->attempts }}"><label>Provider evidence / reason<input name="reason" maxlength="500" required></label><label><input type="checkbox" name="confirm" value="1" required> Verified previous send was not accepted</label><button class="button">Retry</button></form>
@endif</td></tr>@empty<tr><td colspan="7">No deliveries found.</td></tr>@endforelse
</tbody></table></div>{{ $items->links() }}</section>
@endif
@endsection
