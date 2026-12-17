<?php

use App\Http\Controllers\Web\SettlementController as C;
use Illuminate\Support\Facades\Route;

$ids = ['entity' => '[1-9][0-9]{0,18}', 'party' => '[1-9][0-9]{0,18}', 'id' => '[1-9][0-9]{0,18}'];
Route::prefix('workspace/{tenantSlug}/settlement')->name('settlement.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where($ids)->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::prefix('{entity}/{party}')->group(function () {
        Route::get('/', [C::class, 'accountPage'])->name('account');
        Route::get('/export', [C::class, 'export'])->name('export');
        Route::get('/payments/{id}', [C::class, 'payment'])->name('payment');
        Route::get('/requests', [C::class, 'requests'])->name('requests');
        Route::get('/requests/{id}', [C::class, 'requestPage'])->name('requestPage');
        Route::get('/schedules', [C::class, 'schedules'])->name('schedules');
        Route::middleware('throttle:30,1')->group(function () {
            foreach (['record' => 'record', 'payments/{id}/allocate' => 'allocate', 'payments/{id}/reverse' => 'reverse', 'payments/{id}/reconcile' => 'reconcile', 'requests/{id}/review' => 'review', 'schedules' => 'proposeSchedule', 'schedules/{id}/review' => 'reviewSchedule'] as $path => $method) {
                Route::post('/'.$path, [C::class, $method])->block()->name($method);
            }
        });
    });
});
Route::prefix('workspace/{tenantSlug}/vendor/{vendorId}/settlement')->name('vendor.settlement.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->where(['vendorId' => '[1-9][0-9]{0,18}', 'entity' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/{entity}', [C::class, 'accountPage'])->name('account');
    Route::get('/{entity}/export', [C::class, 'export'])->name('export');
});
