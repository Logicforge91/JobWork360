@extends('layouts.manufacturer')
@section('title','Vendor billing access')
@section('description','Enable billing only for explicitly authorized active vendor contacts.')
@section('content')
@include('billing.nav')
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Vendor membership</th><th>Vendor</th><th>Contact</th><th>Membership status</th><th>Billing access</th><th>Action</th></tr></thead><tbody>@foreach($members as $m)<tr><td>{{ $m->id }}</td><td>{{ $m->vendor_id }}</td><td>{{ $m->contact_id }}</td><td>{{ $m->status }}</td><td>{{ $entitlements->get($m->id)?->status??'not granted' }}</td><td><form class="job-form" method="post" action="{{ route('billing.grantVendor',$billingScope) }}">@include('billing.fields')<input type="hidden" name="vendor_membership_id" value="{{ $m->id }}"><select aria-label="Access" name="status">@if($m->status==='active')<option value="active">Grant</option>@endif<option value="revoked">Revoke</option></select>@include('billing.reason')<button class="button">Update access</button></form></td></tr>@endforeach</tbody></table></div>{{ $members->links() }}</section>
@endsection