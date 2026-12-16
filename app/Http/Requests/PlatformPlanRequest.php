<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

final class PlatformPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['request_key' => 'required|uuid', 'reason' => 'required|string|min:8|max:500',
            'code' => 'required|string|regex:/^[a-z][a-z0-9_-]{1,31}$/D', 'name' => 'required|string|max:160',
            'monthly_price' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,15})(\.[0-9]{1,4})?$/D'],
            'currency' => 'required|in:INR', 'features' => 'required|string|max:8000', 'limits_json' => 'required|string|max:8000'];
    }

    public function payload(): array
    {
        $data = $this->validated();
        foreach (['features', 'limits_json'] as $field) {
            try {
                $obj = json_decode($data[$field], false, 8, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages([$field => 'Enter a valid JSON object.']);
            }
            if (! is_object($obj) || count(get_object_vars($obj)) > 50) {
                throw ValidationException::withMessages([$field => 'Use a JSON object with no more than 50 keys.']);
            }
            $map = get_object_vars($obj);
            ksort($map);
            foreach ($map as $key => $value) {
                if (! preg_match('/^[a-z][a-z0-9_]{0,63}$/D', (string) $key) || ($field === 'features' ? ! is_bool($value) : (! is_int($value) || $value < 0 || $value > 1000000000))) {
                    throw ValidationException::withMessages([$field => 'Use lower-case keys and Boolean features or integer limits (0–1,000,000,000).']);
                }
            }
            $data[$field] = (object) $map;
        }

        return $data;
    }
}
