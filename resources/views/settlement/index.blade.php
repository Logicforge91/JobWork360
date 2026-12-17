
@extends($isVendor?'layouts.vendor':'layouts.manufacturer')
@section('title','Vendor financial settlement')
@section('description','Select a legal entity and vendor account to review finance records and balances.')
@section('content')
<section class="panel"><form method="get" class="job-form">
<label>Legal entity<select name="entity" required><option value="">Select entity</option>@foreach($entities as $e)<option value="{{ $e->id }}">{{ $e->legal_name }}</option>@endforeach</select></label>
@if(!$isVendor)<label>Vendor<select name="party" required><option value="">Select vendor</option>@foreach($parties as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->code }})</option>@endforeach</select></label>@endif
<button class="button primary">Open account</button></form>
@if(!$isVendor)<p class="muted">Settlement access requires finance permissions and access to every site of the legal entity.</p>@endif
</section>
@endsection