<input
    type="hidden"
    name="request_key"
    value="{{ (string) \Illuminate\Support\Str::uuid() }}"
/><label
    >Change reason<textarea
        name="reason"
        rows="2"
        minlength="8"
        maxlength="500"
        required
        placeholder="Business reason (no confidential details)"
    ></textarea>
</label>
