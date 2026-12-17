<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PlatformReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['request_key' => 'required|uuid', 'reason' => 'required|string|min:8|max:500'];
    }
}
