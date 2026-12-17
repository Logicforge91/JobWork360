@extends('layouts.manufacturer')
@section('title','Compliance documents')
@section('description','Manage controlled supplier compliance documents and review history.')
@section('content')
<section class="panel"><h2>Document register</h2>
@if($can('upload'))<form method="post" action="{{ route('compliance.create',$workspace->slug) }}" class="form-grid">@csrf<label>Title<input name="title" required maxlength="160"></label><label>Category<select name="category"><option>certificate</option><option>agreement</option><option>challan</option><option>other</option></select></label><label>Site<select name="site_id" required>@foreach($sites as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label><label>Vendor<select name="vendor_id" required>@foreach($vendors as $v)<option value="{{ $v->id }}">{{ $v->display_name }}</option>@endforeach</select></label><button class="button primary">Create register entry</button></form>@endif
<div class="table-wrap"><table><thead><tr><th>Title</th><th>Category</th><th>Site</th><th>Vendor</th></tr></thead><tbody>@forelse($items as $d)<tr><td><a href="{{ route('compliance.show',[$workspace->slug,$d->id]) }}">{{ $d->title }}</a></td><td>{{ $d->category }}</td><td>{{ $d->site_id }}</td><td>{{ $d->vendor_id }}</td></tr>@empty<tr><td colspan="4">No compliance documents registered.</td></tr>@endforelse</tbody></table></div>{{ $items->links() }}</section>
@endsection
