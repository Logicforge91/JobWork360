<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PlatformSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['request_key' => 'required|uuid', 'reason' => 'required|string|min:8|max:500',
            'plan_id' => 'required|string|regex:/^[1-9][0-9]{0,19}$/D', 'status' => 'required|in:'.implode(',', array_keys(config('reference.platform.subscription_statuses'))),
            'start_at' => 'required|date_format:Y-m-d\TH:i', 'end_at' => 'required|date_format:Y-m-d\TH:i|after:start_at',
            'external_ref' => 'nullable|string|max:120'];
    }
}
