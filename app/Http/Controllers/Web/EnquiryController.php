<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\MarketingEnquiryRequest;
use App\Models\MarketingEnquiry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class EnquiryController
{
    public function contact(): View
    {
        return $this->form('contact', 'general');
    }

    public function demo(Request $request): View
    {
        $plan = $request->query('plan');

        return $this->form('demo', in_array($plan, ['starter', 'professional', 'enterprise'], true) ? $plan : 'general');
    }

    private function form(string $kind, string $interest): View
    {
        return view('marketing.enquiry', ['kind' => $kind, 'interest' => $interest,
            'enabled' => app()->environment('local', 'testing') && config('marketing.capture_test_enquiries')]);
    }

    public function storeContact(MarketingEnquiryRequest $request): RedirectResponse
    {
        return $this->store($request, 'contact');
    }

    public function storeDemo(MarketingEnquiryRequest $request): RedirectResponse
    {
        return $this->store($request, 'demo');
    }

    private function store(MarketingEnquiryRequest $request, string $kind): RedirectResponse
    {
        MarketingEnquiry::create(Arr::only($request->validated(), ['company', 'email', 'interest', 'message']) + [
            'kind' => $kind, 'consented_at' => now(),
        ]);

        return redirect()->route($kind)->with('enquiry_saved', 'Test enquiry saved locally. No message was sent and no demo has been booked.');
    }
}
