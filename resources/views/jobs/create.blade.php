@extends ('layouts.manufacturer')
@section ('title','Create job order')
@section ('description','Choose an assigned manufacturing site and subcontractor. An approved matching INR base-unit rate is required.')
@section ('content')
    <a href="{{ route('jobs.index',$workspace->slug) }}">Back to job orders</a>
    <form
        class="panel job-form"
        method="post"
        action="{{ route('jobs.store',$workspace->slug) }}"
    >
        @include ('jobs.key')
        <h2>Work assignment</h2>
        <div class="job-fields">
            @foreach (['site_id'=>['sites','Site','name'],'vendor_id'=>['vendors','Vendor','display_name'],'process_id'=>['processes','Process','name']] as $key=>[$list,$label,$field])
                <label
                    >{{ $label }}<select name="{{ $key }}" required>
                        <option value="">
                            Select {{ strtolower($label) }}
                        </option>
                        @foreach ($choices[$list] as $row)
                            <option
                                value="{{ $row->id }}"
                                @selected ((string)old($key)===(string)$row->id)
                            >
                                {{ $row->code }} · {{ $row->$field }}
                            </option>
                        @endforeach</select
                ></label>
            @endforeach
        </div>
        @include ('jobs.dates')
        <h2>First material line</h2>
        @include ('jobs.line-fields')
        <p class="muted">Additional materials can be added in the draft. A server-selected rate is snapshotted at submission.</p>
        <button type="submit" class="button">Save draft</button>
    </form>
@endsection
