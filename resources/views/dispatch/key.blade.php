@csrf
<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
@if(isset($d))<input type="hidden" name="version" value="{{ $d->row_version }}">@endif
