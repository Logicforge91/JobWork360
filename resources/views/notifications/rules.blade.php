@extends('layouts.manufacturer')
@section('title','Workflow automation rules')
@section('description','Configure site-scoped reminders and approval escalations. Rules never approve or amend business records.')
@section('content')
@include('notifications.nav')
@if($can('rpt-02.createReminder'))
<section class="panel"><h2>Create paused rule</h2><p>Choose one saved template, a site and a recipient role, or the assigned vendor for permitted job triggers. Email is supplemental to the in-app notice and requires individual opt-in.</p>
<form method="post" class="job-form" action="{{ route('notify.createRule',$scope) }}">@include('billing.fields')
<div class="job-fields">
<label>Site<select name="site_id" required><option value="">Select site</option>@foreach($siteRows as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
<label>Trigger<select name="trigger" required><option value="">Select trigger</option>@foreach($triggers as $code=>$info)<option value="{{ $code }}">{{ $info[0] }} ({{ $info[2] }})</option>@endforeach</select></label>
<label>Threshold<input name="threshold" type="number" min="0" max="168" value="0" required></label>
<label>Template<select name="template_id" required><option value="">Select template</option>@foreach($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
<label>Audience<select name="audience" required><option value="role">Internal role</option><option value="vendor">Assigned vendor (job triggers only)</option></select></label>
<label>Role (blank for vendor)<select name="role_id"><option value="">None</option>@foreach($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></label>
<label>Channel<select name="channel"><option value="in_app">In-app only</option><option value="email">In-app + opt-in email</option></select></label>
</div><p>Event: threshold 0. Due date: 0–30 calendar days before due (includes overdue). Approval escalation: 1–168 hours since pending state update.</p>
<button class="button primary">Create paused rule</button></form></section>
@endif
<section class="panel"><h2>Rules at assigned sites</h2><p>@if(config('notifications.scheduler_enabled')) Scheduler enabled. @else Automatic processing is disabled. @endif</p>
<div class="table-wrap"><table><thead><tr><th>Trigger</th><th>Site</th><th>Audience</th><th>Template</th><th>Threshold</th><th>Channel</th><th>Status</th><th>Next scan</th><th>Action</th></tr></thead><tbody>
@forelse($items as $r)
<tr><td>{{ $r->trigger_code }}</td><td>{{ $r->site_id }}</td><td>{{ $r->audience }} {{ $r->recipient_role_id??'' }}</td><td>{{ $r->template_name }}</td><td>{{ $r->threshold }}</td><td>{{ $r->channel==='email'?'In-app + email':'In-app' }}</td><td>{{ $r->enabled?'Active':'Paused' }} {{ $r->last_error??'' }}</td><td>{{ $r->next_scan_at??'On event / paused' }}</td>
<td>@if($can('rpt-02.updateReminder'))<form class="job-form" method="post" action="{{ route('notify.toggle',array_merge($scope,[$r->rule_id])) }}">@include('billing.fields',['version'=>$r->row_version])
<input type="hidden" name="state" value="{{ $r->enabled?'paused':'active' }}">
<label>Reason<input name="reason" required maxlength="500"></label><label><input type="checkbox" name="confirm" value="1" required> Confirm</label><button class="button">{{ $r->enabled?'Pause':'Activate' }}</button></form>@endif</td></tr>
@empty<tr><td colspan="9">No rules at assigned sites.</td></tr>@endforelse
</tbody></table></div>{{ $items->links() }}</section>
@endsection
