@extends ('layouts.manufacturer')
@section ('title','Create job order')
@section ('description','Create a controlled subcontracting assignment in four guided steps.')
@section ('content')
<a href="{{ route('jobs.index',$workspace->slug) }}">Back to job orders</a>
<form class="panel job-form jw-wizard" method="post" action="{{ route('jobs.store',$workspace->slug) }}" data-jw-wizard>
    @include ('jobs.key')
    <ol class="jw-wizard__steps" aria-label="Job creation steps"><li class="is-active">Assignment</li><li>Schedule</li><li>Materials</li><li>Review</li></ol>
    <section class="jw-wizard__step is-active" data-wizard-step="1"><h2>1. Work assignment</h2><p class="muted">Choose the authorised site, vendor and manufacturing process.</p><div class="job-fields">@foreach (['site_id'=>['sites','Site','name'],'vendor_id'=>['vendors','Vendor','display_name'],'process_id'=>['processes','Process','name']] as $key=>[$list,$label,$field])<label>{{ $label }}<select name="{{ $key }}" required><option value="">Select {{ strtolower($label) }}</option>@foreach ($choices[$list] as $row)<option value="{{ $row->id }}" @selected ((string)old($key)===(string)$row->id)>{{ $row->code }} · {{ $row->$field }}</option>@endforeach</select></label>@endforeach</div></section>
    <section class="jw-wizard__step" data-wizard-step="2"><h2>2. Schedule</h2><p class="muted">Set the planned dispatch and completion dates.</p>@include ('jobs.dates')</section>
    <section class="jw-wizard__step" data-wizard-step="3"><h2>3. First material line</h2><p class="muted">Add the first material requirement. More lines can be added after saving the draft.</p>@include ('jobs.line-fields')</section>
    <section class="jw-wizard__step" data-wizard-step="4"><h2>4. Review and save</h2><div class="jw-review"><p>Confirm the assignment, schedule and material line before creating the draft.</p><p class="muted">The server selects and snapshots the approved INR base-unit rate. Creating a draft does not approve or dispatch work.</p></div></section>
    <div class="jw-wizard__actions"><button type="button" class="button subtle" data-wizard-prev disabled>Back</button><button type="button" class="button primary" data-wizard-next>Continue</button><button type="submit" class="button primary" data-wizard-submit hidden>Save draft</button></div>
</form>
@endsection
