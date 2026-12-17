<?php

use App\Http\Controllers\Web\ManufacturerController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/manufacturer')->name('manufacturer.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer:read'])->group(function () {
    Route::get('/', [C::class, 'dashboard'])->name('dashboard');
    Route::get('/sites', [C::class, 'sites'])->name('sites');
    Route::get('/warehouses', [C::class, 'warehouses'])->name('warehouses');
    Route::get('/settings', [C::class, 'settings'])->name('settings');
    Route::get('/notifications', [C::class, 'notifications'])->middleware('jw.manufacturer:notifications')->name('notifications');
    Route::get('/approvals', [C::class, 'approvals'])->name('approvals');
    Route::middleware('jw.manufacturer:owner')->group(function () {
        Route::get('/company', [C::class, 'company'])->name('company');
        Route::get('/{kind}/create', [C::class, 'create'])->whereIn('kind', ['entities', 'sites', 'warehouses'])->name('create');
        Route::get('/{kind}/{id}/edit', [C::class, 'edit'])->whereIn('kind', ['entities', 'sites', 'warehouses'])->whereNumber('id')->name('edit');
        Route::post('/{kind}', [C::class, 'store'])->whereIn('kind', ['entities', 'sites', 'warehouses'])->middleware('throttle:20,1')->block()->name('store');
        Route::post('/{kind}/{id}', [C::class, 'update'])->whereIn('kind', ['entities', 'sites', 'warehouses'])->whereNumber('id')->middleware('throttle:20,1')->block()->name('update');
    });
});
