<?php

use App\Http\Controllers\Web\VendorOnboardingController as A;
use App\Http\Controllers\Web\VendorPortalController as V;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/vendor/{vendorId}')->where(['vendorId' => '[1-9][0-9]{0,19}'])->name('vendor.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->group(function () {
    Route::get('/', [V::class, 'dashboard'])->name('dashboard');
    Route::get('/jobs', [V::class, 'jobs'])->name('jobs');
    Route::get('/jobs/{id}', [V::class, 'job'])->whereNumber('id')->name('job');
    Route::get('/dispatches', [V::class, 'dispatches'])->name('dispatches');
    Route::get('/dispatches/allocations/{id}', [V::class, 'receipt'])->whereNumber('id')->name('receipt');
    Route::post('/dispatches/allocations/{id}/report', [V::class, 'report'])->whereNumber('id')->middleware('throttle:20,1')->block()->name('report');
    Route::get('/profile', [V::class, 'profile'])->name('profile');
    Route::get('/notifications', [V::class, 'notifications'])->name('notifications');
});
Route::prefix('workspace/{tenantSlug}/vendor-admin')->name('vendoradmin.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer:owner'])->where(['id' => '[1-9][0-9]{0,18}', 'invite' => '[1-9][0-9]{0,18}', 'contact' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [A::class, 'index'])->name('index');
    Route::get('/reports', [A::class, 'reports'])->name('reports');
    Route::get('/{id}', [A::class, 'show'])->name('show');
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/', [A::class, 'create'])->block()->name('create');
        Route::post('/{id}/invite', [A::class, 'invite'])->block()->name('invite');
        Route::post('/{id}/invitations/{invite}/revoke', [A::class, 'revoke'])->block()->name('revoke');
        Route::post('/{id}/contacts/{contact}/disable', [A::class, 'disable'])->block()->name('disable');
    });
});
Route::prefix('join/vendor/{tenantSlug}/{token}')->where(['token' => '[a-f0-9]{64}'])->name('vendor.join.')->middleware(['jw.access', 'throttle:10,1'])->group(function () {
    Route::get('/', [A::class, 'join'])->name('show');
    Route::post('/identity', [A::class, 'identity'])->middleware('guest')->block()->name('identity');
    Route::post('/accept', [A::class, 'accept'])->middleware(['auth', 'jw.verified:mfa'])->block()->name('accept');
});
