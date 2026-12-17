@extends('layouts.manufacturer')
@section('title','Tax configuration')
@section('description','Configure independently reviewed percentage rules. Tax compliance is not inferred.')
@section('content')
@include('billing.nav')
@if($can('fin-05.manageTaxRules'))
<section class="panel"><h2>Propose site rule</h2><form class="job-form" method="post" action="{{ route('billing.proposeTax',$billingScope) }}">@include('billing.fields')<label>Site<select name="site_id" required>@foreach($sites as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label><label>Reviewed tax label<input name="label" maxlength="100" required></label><label>Percentage<input name="percent" required inputmode="decimal"></label>@include('billing.reason')<button class="button primary">Propose rule</button></form></section>
@endif
<section class="panel"><h2>Rule history</h2><div class="table-wrap"><table><thead><tr><th>Site</th><th>Version</th><th>Label</th><th>%</th><th>Status</th><th>Review</th></tr></thead><tbody>@foreach($items as $t)<tr><td>{{ $t->site_id }}</td><td>{{ $t->version }}</td><td>{{ $t->label }}</td><td>{{ $t->percent }}</td><td>{{ $t->status }}</td><td>@if($t->status==='proposed'&&(string)$t->created_by!==(string)$workspace->membership_id&&$can('fin-05.approveTaxRules'))<form class="job-form" method="post" action="{{ route('billing.reviewTax',[$workspace->slug,$t->id]) }}">@include('billing.fields',['version'=>$t->row_version])@include('billing.reason')<select aria-label="Decision" name="decision"><option value="approve">Activate</option><option value="reject">Reject</option></select><button class="button">Review</button></form>@endif</td></tr>@endforeach</tbody></table></div>{{ $items->links() }}</section>
@endsection