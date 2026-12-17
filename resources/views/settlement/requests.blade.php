@extends('layouts.manufacturer')
@section('title','Settlement approval queue')
@section('description',$party->display_name.' · '.$entity->legal_name)
@section('content')
@include('settlement.nav')
<section class="panel"><form class="job-form" method="get"><label>State<select name="status"><option value="">All</option>@foreach(['proposed','approved','rejected'] as $s)<option @selected(request('status')===$s) value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select></label><button class="button">Filter</button></form><div class="table-wrap"><table><thead><tr><th>Request</th><th>Action</th><th>Reference/target</th><th>Amount INR</th><th>Status</th></tr></thead><tbody>@forelse($items as $r)<tr><td><a href="{{ route('settlement.requestPage',array_merge($args,[$r->id])) }}">#{{ $r->id }}</a></td><td>{{ ucfirst($r->action) }}</td><td>{{ $r->external_ref??$r->target_payment_id }}</td><td>{{ $r->amount }}</td><td>{{ $r->status }}</td></tr>@empty<tr><td colspan="5">No requests.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection