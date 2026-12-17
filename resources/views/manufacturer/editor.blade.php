@extends ('layouts.manufacturer')
@section ('title',($record?'Edit ':'Add ').strtolower($type['label']))
@section ('description','Owner-only configuration. Recent MFA is required for saving changes.')
@section ('content')
    @php ($address=$record && $kind!=='warehouses'?json_decode($record->address_json??'{}',true):[])
    <section class="panel">
        <form
            method="post"
            class="mfg-form"
            action="{{ $record?route('manufacturer.update',[$workspace->slug,$kind,$record->id]):route('manufacturer.store',[$workspace->slug,$kind]) }}"
            data-confirm="Save this organisation record?"
        >
            @csrf
            <input
                type="hidden"
                name="request_key"
                value="{{ (string) \Illuminate\Support\Str::uuid() }}"
            />
            @if ($record)
                <input
                    type="hidden"
                    name="version"
                    value="{{ $record->profile_version }}"
                />
                <p>Code: <strong>{{ $record->code }}</strong> (read-only)</p>
            @else
                <label
                    >Code<input
                        name="code"
                        required
                        maxlength="32"
                        pattern="[A-Za-z0-9][A-Za-z0-9_\-]*"
                        value="{{ old('code') }}"
                /></label>
            @endif
            <label
                >Name<input
                    name="name"
                    required
                    maxlength="160"
                    value="{{ old('name',$record?->{$type['name']}) }}"
            /></label>
            @if ($type['parent'])
                @if ($record)
                    <p>Parent ID: {{ $record->{$type['parent']} }} (read-only)</p>
                @else
                    <label
                        >{{ $kind==='sites'?'Legal entity':'Site' }}<select
                            required
                            name="parent_id"
                        >
                            <option value="">Select a parent</option>
                            @foreach ($parents as $parent)
                                <option
                                    value="{{ $parent->id }}"
                                    @selected ((string)old('parent_id')===(string)$parent->id)
                                >
                                    {{ $parent->code }} — {{ $parent->label }}
                                </option>
                            @endforeach</select
                    ></label>
                @endif
            @endif
            @if ($kind==='entities')
                <label
                    >GSTIN (optional)<input
                        name="gstin"
                        maxlength="15"
                        value="{{ old('gstin', $record && property_exists($record, 'gstin') ? $record->gstin : null) }}"
                    /><small
                        >Format check only; no GST registry verification.</small
                    ></label
                >
            @endif
            @if ($kind!=='warehouses')
                <label
                    >Business address<textarea
                        name="address"
                        maxlength="250"
                        rows="3"
                        >{{ old('address',$address['line1']??'') }}</textarea
                    ></label
                ><label
                    >City<input
                        name="city"
                        maxlength="100"
                        value="{{ old('city',$address['city']??'') }}" /></label
                ><label
                    >Postal code<input
                        name="postal_code"
                        maxlength="20"
                        value="{{ old('postal_code',$address['postal_code']??'') }}"
                /></label>
            @endif
            <label
                >Reason for change<input
                    name="reason"
                    required
                    minlength="3"
                    maxlength="500"
                    value="{{ old('reason') }}"
            /></label>
            <div class="mfg-actions">
                <button type="submit" class="button primary">Save record</button
                ><a
                    class="button subtle"
                    href="{{ route('manufacturer.'.($kind==='entities'?'company':$kind),$workspace->slug) }}"
                    >Cancel</a
                >
            </div>
        </form>
    </section>
@endsection
