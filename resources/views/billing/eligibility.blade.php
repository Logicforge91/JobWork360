@extends('layouts.manufacturer')
@section('title','Billing eligibility')
@section('description','Generate billing sources from approved job closure evidence.')
@section('content')
@include('billing.nav')
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Job</th><th>Site</th><th>Vendor</th><th>Action</th></tr></thead><tbody>@forelse($items as $j)<tr><td>JOB-{{ $j->id }}</td><td>{{ $j->site_id }}</td><td>{{ $j->vendor_id }}</td><td><a href="{{ route('billing.eligibilityJob',[$workspace->slug,$j->id]) }}">Review sources</a></td></tr>@empty<tr><td colspan="4">No approved closed jobs.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection