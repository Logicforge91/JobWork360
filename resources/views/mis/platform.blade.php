@extends('layouts.platform')
@section('title','Platform analytics')
@section('heading','Platform analytics')
@section('description','Aggregate SaaS tenant, plan and subscription metadata only. No tenant operational or financial data.')
@section('content')
<section class="panel"><h2>Tenant counts</h2><div class="table-wrap"><table><thead><tr><th>Status</th><th>Tenants</th></tr></thead><tbody>@foreach($tenants as $t)<tr><td>{{ $t->status }}</td><td>{{ $t->total }} @if($tenants->sum('total')>0)<meter min="0" max="{{ $tenants->sum('total') }}" value="{{ $t->total }}" aria-label="{{ $t->status }} tenants">{{ $t->total }}</meter>@endif</td></tr>@endforeach</tbody></table></div><p>Tenants created in last 30 UTC calendar days: <strong>{{ $new }}</strong></p></section>
<section class="panel"><h2>Effective subscriptions</h2><p>Distinct active tenants per effective active/trial status. A tenant can occur in both status groups; do not sum these counts.</p><div class="table-wrap"><table><thead><tr><th>Status</th><th>Distinct tenants</th></tr></thead><tbody>@foreach($subs as $s)<tr><td>{{ $s->status }}</td><td>{{ $s->tenants }}</td></tr>@endforeach</tbody></table></div></section>
<section class="panel"><h2>Plan catalog</h2><div class="table-wrap"><table><thead><tr><th>Status</th><th>Plan versions</th></tr></thead><tbody>@foreach($plans as $p)<tr><td>{{ $p->status }}</td><td>{{ $p->total }}</td></tr>@endforeach</tbody></table></div></section>
@endsection