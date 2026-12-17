@csrf
<input
    type="hidden"
    name="request_key"
    value="{{ (string) \Illuminate\Support\Str::uuid() }}"
/><label
    >Reason for change<input
        name="reason"
        required
        minlength="3"
        maxlength="500"
        placeholder="Explain this access change"
/></label>
