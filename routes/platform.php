<?php

use App\Http\Controllers\Web\PlatformController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')->name('platform.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.platform:read'])->group(function () {
    Route::get('/', [C::class, 'dashboard'])->name('dashboard');
    Route::get('/tenants', [C::class, 'tenants'])->name('tenants.index');
    Route::get('/tenants/{id}', [C::class, 'tenant'])->whereNumber('id')->name('tenants.show');
    Route::post('/tenants/{id}/status', [C::class, 'tenantStatus'])->whereNumber('id')->middleware(['jw.platform:tenant.manage', 'throttle:20,1'])->block()->name('tenants.status');
    Route::get('/plans', [C::class, 'plans'])->name('plans.index');
    Route::get('/plans/create', [C::class, 'createPlan'])->middleware('jw.platform:plan.manage')->name('plans.create');
    Route::post('/plans', [C::class, 'storePlan'])->middleware(['jw.platform:plan.manage', 'throttle:20,1'])->block()->name('plans.store');
    Route::get('/plans/{id}', [C::class, 'plan'])->whereNumber('id')->name('plans.show');
    Route::post('/plans/{id}/retire', [C::class, 'retirePlan'])->whereNumber('id')->middleware(['jw.platform:plan.manage', 'throttle:20,1'])->block()->name('plans.retire');
    Route::get('/subscriptions', [C::class, 'subscriptions'])->name('subscriptions.index');
    Route::post('/tenants/{id}/subscriptions', [C::class, 'assignSubscription'])->whereNumber('id')->middleware(['jw.platform:subscription.manage', 'throttle:20,1'])->block()->name('subscriptions.assign');
    Route::post('/tenants/{id}/subscriptions/{subscription}/suspend', [C::class, 'suspendSubscription'])->whereNumber(['id', 'subscription'])->middleware(['jw.platform:subscription.manage', 'throttle:20,1'])->block()->name('subscriptions.suspend');
    Route::get('/reports', [C::class, 'reports'])->name('reports');
    Route::get('/audit', [C::class, 'audit'])->middleware('jw.platform:audit.read')->name('audit');
    Route::get('/settings', [C::class, 'settings'])->name('settings');
});
