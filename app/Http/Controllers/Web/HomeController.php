<?php

namespace App\Http\Controllers\Web;

use App\Models\HomePage;
use Illuminate\Contracts\View\View;

final class HomeController
{
    public function index(HomePage $page): View
    {
        return view('home.index', $page->content());
    }
}