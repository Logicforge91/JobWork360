<?php

namespace App\Http\Requests;

use App\Models\MarketingContent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MarketingEnquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app()->environment('local', 'testing') && config('marketing.capture_test_enquiries');
    }

    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'interest' => ['nullable', Rule::in(array_merge(['general'], array_keys(app(MarketingContent::class)->plans())))],
            'message' => ['nullable', 'string', 'max:1000'],
            'consent' => ['accepted'],
            'website' => ['prohibited'], // honeypot (empty field permitted)
        ];
    }
}
