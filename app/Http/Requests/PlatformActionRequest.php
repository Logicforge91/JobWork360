<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PlatformActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    } // Route middleware + locked service authorization.

    public function rules(): array
    {
        $statuses = implode(',', config('reference.platform.tenant_access_statuses'));

        return ['request_key' => 'required|uuid', 'reason' => 'required|string|min:8|max:500', 'status' => 'required|in:'.$statuses.'|different:expected_status', 'expected_status' => 'required|in:'.$statuses];
    }
}
