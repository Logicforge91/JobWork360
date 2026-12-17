@extends ('layouts.platform')
@section ('title','New plan version')
@section ('heading','Create a plan version')
@section ('description','The next version number is generated automatically for the selected code. INR only in this release.')
@section ('actions')
    <a class="button subtle" href="{{ route('platform.plans.index') }}"
        >← Plans</a
    >
@endsection
@section ('content')
    <section class="panel">
        <form
            method="post"
            action="{{ route('platform.plans.store') }}"
            class="stack"
            data-confirm="Publish this immutable plan version?"
        >
            @csrf
            <div class="form-grid">
                <label
                    >Code<input
                        name="code"
                        required
                        maxlength="32"
                        pattern="[a-z][a-z0-9_-]{1,31}"
                        placeholder="starter"
                        value="{{ old('code') }}" /></label
                ><label
                    >Name<input
                        name="name"
                        required
                        maxlength="160"
                        value="{{ old('name') }}" /></label
                ><label
                    >Monthly price<input
                        name="monthly_price"
                        required
                        inputmode="decimal"
                        placeholder="999.0000"
                        value="{{ old('monthly_price') }}" /></label
                ><label
                    >Currency<select name="currency">
                        <option>INR</option>
                    </select></label
                ><label
                    >Features (JSON Boolean flags)<textarea
                        class="code-input"
                        name="features"
                        rows="6"
                        required
                        maxlength="8000"
                        >{{ old('features','{"job_orders":true,"material_tracking":true}') }}</textarea
                    ></label
                ><label
                    >Limits (JSON integer values)<textarea
                        class="code-input"
                        name="limits_json"
                        rows="6"
                        required
                        maxlength="8000"
                        >{{ old('limits_json','{"internal_users":3,"vendors":10}') }}</textarea
                    >
                </label>
            </div>
            @include ('platform.partials.reason')
            <button type="submit" class="button primary">
                Publish plan version
            </button>
        </form>
        <p class="muted">Feature and limit keys are configuration proposals. The manufacturing entitlement enforcement layer is not implemented yet.</p>
    </section>
@endsection
