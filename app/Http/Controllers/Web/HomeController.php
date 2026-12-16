<?php

namespace App\Http\Controllers\Web;

use App\Models\HomePage;
use App\Models\MarketingContent;
use Illuminate\Contracts\View\View;

final class HomeController
{
    public function index(HomePage $page, MarketingContent $catalogue): View
    {
        return view('home.index', array_replace($page->content(), [
            'features' => $catalogue->features(), 'industries' => $catalogue->industries(),
            'plans' => $catalogue->plans(),
        ]));
    }
}
