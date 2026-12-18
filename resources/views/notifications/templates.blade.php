@extends('layouts.manufacturer')
@section('title','Notification templates')
@section('description','Create reusable in-app and email message templates for authorized operational events.')
@section('content')
@include('notifications.nav')

@if($can('rpt-06.manageTemplates'))
<section class="panel">
    <div class="panel-heading"><div><h2>Create template</h2><p>Templates contain notification copy only; they do not trigger actions or approve records.</p></div></div>
    <form method="post" class="job-form" action="{{ route('notify.createTemplate', $scope) }}">
        @include('billing.fields')
        <div class="job-fields">
            <label>Name<input name="name" value="{{ old('name') }}" maxlength="120" required></label>
            <label>Subject<input name="subject" value="{{ old('subject') }}" maxlength="120" required></label>
        </div>
        <label>Message body<textarea name="body" rows="6" maxlength="1000" required>{{ old('body') }}</textarea></label>
        <button class="button primary" type="submit">Create template</button>
    </form>
</section>
@endif

<section class="panel">
    <div class="panel-heading"><div><h2>Saved templates</h2><p>Tenant-scoped notification content available to authorized rules.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Name</th><th>Subject</th><th>Updated</th></tr></thead><tbody>
    @forelse($items as $item)
        <tr><td><strong>{{ $item->name }}</strong></td><td>{{ $item->subject }}</td><td>{{ $item->updated_at }}</td></tr>
    @empty
        <tr><td colspan="3"><span class="muted">No notification templates have been created yet.</span></td></tr>
    @endforelse
    </tbody></table></div>
    {{ $items->links() }}
</section>
@endsection
