@csrf
<input
    type="hidden"
    name="request_key"
    value="{{ (string)\Illuminate\Support\Str::uuid() }}"
/>
@if (isset($job))
    <input type="hidden" name="version" value="{{ $job->row_version }}" />
@endif
