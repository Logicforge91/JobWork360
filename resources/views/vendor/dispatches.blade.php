@extends('layouts.vendor')
@section('title','Incoming materials')
@section('description','Posted allocations associated with approved jobs.')
@section('content')
@if(\App\Modules\Dispatch\Application\DispatchService::enabled())<div class="vm-nav"><a class="button" href="{{ route('vendor.custody',$scope) }}">My transit and custody balances</a></div>@endif
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Dispatch</th><th>Allocation</th><th>Expected</th><th>Report status</th><th>Action</th></tr></thead><tbody>@forelse($items as $item)<tr><td>#{{ $item->dispatch_id }}</td><td>#{{ $item->id }}</td><td>{{ $item->quantity }} {{ $item->unit }}</td><td>{{ $item->report_status ?? 'Not reported' }}</td><td><a href="{{ route('vendor.receipt',[...$scope,$item->id]) }}">Review</a></td></tr>@empty<tr><td colspan="5">No posted material allocations.</td></tr>@endforelse</tbody></table></div><div class="vendor-pagination">@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif<span>Page {{ $items->currentPage() }}</span>@if($items->hasMorePages())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</div></section>
@endsection

