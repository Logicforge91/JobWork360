<?php

namespace App\Http\Controllers\Web;

use App\Models\HomePage;
use App\Models\MarketingContent;
use Illuminate\Contracts\View\View;

final class MarketingController
{
    public function features(MarketingContent $catalogue): View
    {
        return view('marketing.features', ['items' => $catalogue->features()]);
    }

    public function feature(string $slug, MarketingContent $catalogue): View
    {
        $item = $catalogue->features()[$slug] ?? abort(404);

        return view('marketing.detail', ['item' => $item, 'kind' => 'Feature', 'back' => 'features']);
    }

    public function industries(MarketingContent $catalogue): View
    {
        return view('marketing.industries', ['items' => $catalogue->industries()]);
    }

    public function industry(string $slug, MarketingContent $catalogue): View
    {
        $item = $catalogue->industries()[$slug] ?? abort(404);

        return view('marketing.detail', ['item' => $item, 'kind' => 'Industry', 'back' => 'industries']);
    }

    public function workflow(HomePage $page): View
    {
        return view('marketing.workflow', $page->content());
    }

    public function pricing(MarketingContent $catalogue): View
    {
        return view('marketing.pricing', ['plans' => $catalogue->plans()]);
    }

    public function faq(HomePage $page): View
    {
        return view('marketing.faq', $page->content());
    }

    public function about(): View
    {
        return view('marketing.about');
    }

    public function privacy(): View
    {
        return view('marketing.privacy');
    }

    public function access(): View
    {
        return view('marketing.access');
    }
}
