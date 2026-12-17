<?php

use App\Http\Controllers\Web\EnquiryController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\MarketingController;
use Illuminate\Support\Facades\Route;

Route::get('/language/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['en', 'kn', 'hi'], true), 404);
    session(['locale' => $locale]);
    return back();
})->whereIn('locale', ['en', 'kn', 'hi'])->name('language.switch');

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
// Vue engineering preview stays at /engineering and /plan/*.

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\WorkspaceController;

Route::middleware('jw.access')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1')->block();
        Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,10')->block();
        Route::get('/forgot-password', [AuthController::class, 'forgotForm'])->name('password.request');
        Route::post('/forgot-password', [AuthController::class, 'forgot'])->middleware('throttle:5,10')->name('password.email');
        Route::get('/reset-password/{token}', [AuthController::class, 'resetForm'])->name('password.reset');
        Route::post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:5,10')->name('password.update');
    });
    Route::middleware(['auth', 'jw.verified:session'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->block();
        Route::get('/email/verify', [AuthController::class, 'verificationNotice'])->name('verification.notice');
        Route::post('/email/verification-notification', [AuthController::class, 'resend'])->middleware('throttle:3,10')->name('verification.send');
        Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'confirmEmailForm'])->middleware(['signed', 'throttle:10,1'])->name('verification.verify');
        Route::post('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware(['signed', 'throttle:10,1'])->block();
        Route::middleware('jw.verified:email')->group(function () {
            Route::get('/mfa', [AuthController::class, 'mfaForm'])->name('mfa.show')->block();
            Route::post('/mfa', [AuthController::class, 'mfa'])->middleware('throttle:10,1')->name('mfa.verify')->block();
            Route::middleware('jw.verified:mfa')->group(function () {
                Route::get('/mfa/recovery', [AuthController::class, 'recovery'])->name('mfa.recovery')->block();
                Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces');
                Route::get('/workspace/{tenantSlug}', [WorkspaceController::class, 'show'])->name('workspace.show');
                Route::get('/account/sessions', [WorkspaceController::class, 'sessions'])->name('sessions.index');
                Route::post('/account/sessions/{id}/revoke', [WorkspaceController::class, 'revoke'])->whereNumber('id')->name('sessions.revoke')->block();
                Route::get('/account', [AuthController::class, 'account'])->name('account');
                Route::post('/account/profile', [AuthController::class, 'updateAccount'])->name('account.profile')->block();
                Route::post('/account/password', [AuthController::class, 'updatePassword'])->name('account.password')->block();
            });
        });
    });
});
require __DIR__.'/platform.php';
require __DIR__.'/team.php';
require __DIR__.'/manufacturer.php';
require __DIR__.'/vendor.php';
require __DIR__.'/vendormaster.php';
require __DIR__.'/inventory.php';
require __DIR__.'/jobs.php';
require __DIR__.'/dispatch.php';
require __DIR__.'/receipts.php';
require __DIR__.'/reconciliation.php';
require __DIR__.'/billing.php';
require __DIR__.'/settlement.php';
require __DIR__.'/mis.php';
require __DIR__.'/notifications.php';
require __DIR__.'/documents.php';
require __DIR__.'/gst.php';
require __DIR__.'/integrations.php';
