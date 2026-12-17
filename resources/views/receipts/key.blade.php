@csrf
<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
@if(isset($receipt))<input type="hidden" name="version" value="{{ $receipt->row_version }}">@endif