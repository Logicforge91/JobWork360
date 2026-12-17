@csrf
<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
@if(isset($version))<input type="hidden" name="version" value="{{ $version }}">@endif