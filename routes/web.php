
<?php

use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\MarketingController;
use App\Http\Controllers\Web\EnquiryController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/features', [MarketingController::class, 'features'])->name('features');
Route::get('/features/{slug}', [MarketingController::class, 'feature'])->name('features.show');
Route::get('/workflow', [MarketingController::class, 'workflow'])->name('workflow');
Route::get('/industries', [MarketingController::class, 'industries'])->name('industries');
Route::get('/industries/{slug}', [MarketingController::class, 'industry'])->name('industries.show');
Route::get('/pricing', [MarketingController::class, 'pricing'])->name('pricing');
Route::get('/about', [MarketingController::class, 'about'])->name('about');
Route::get('/faq', [MarketingController::class, 'faq'])->name('faq');
Route::get('/privacy', [MarketingController::class, 'privacy'])->name('privacy');
Route::get('/access', [MarketingController::class, 'access'])->name('access');

Route::get('/contact', [EnquiryController::class, 'contact'])->name('contact');
Route::get('/demo', [EnquiryController::class, 'demo'])->name('demo');
Route::post('/contact', [EnquiryController::class, 'storeContact'])->middleware('throttle:5,1')->name('contact.store');
Route::post('/demo', [EnquiryController::class, 'storeDemo'])->middleware('throttle:5,1')->name('demo.store');
