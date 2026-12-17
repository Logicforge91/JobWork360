<?php

namespace App\Http\Controllers\Web;

use App\Models\HomePage;
use App\Models\MarketingContent;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HomeController
{
    public function index(HomePage $page, MarketingContent $catalogue): View
    {
        $activity = [
            'job' => null,
            'dispatched' => null,
            'accepted' => null,
            'rejected' => null,
            'vendor' => null,
        ];

        if (Schema::hasTable('job_orders')) {
            $job = DB::table('job_orders')->latest('id')->first(['id', 'status']);
            $activity['job'] = $job;
        }
        if (Schema::hasTable('dispatch_allocations')) {
            $activity['dispatched'] = DB::table('dispatch_allocations')->sum('quantity');
        }
        if (Schema::hasTable('receipt_lines')) {
            $activity['accepted'] = DB::table('receipt_lines')->sum('base_quantity');
        }
        if (Schema::hasTable('custody_balances')) {
            $activity['vendor'] = DB::table('custody_balances')
                ->where('base_quantity', '>', 0)
                ->sum('base_quantity');
        }

        return view('home.index', array_replace($page->content(), [
            'features' => $catalogue->features(), 'industries' => $catalogue->industries(),
            'plans' => $catalogue->plans(),
            'activity' => $activity,
        ]));
    }
}
