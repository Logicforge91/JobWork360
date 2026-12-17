<?php

use App\Http\Controllers\Web\MisController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/mis')->name('mis.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}', 'code' => 'jobs|vendors|inventory|quality|material|payables|margin', 'format' => 'csv|xlsx|pdf'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/reports/{code}', [C::class, 'report'])->name('report');
    Route::get('/reports/{code}/export/{format}', [C::class, 'export'])->name('export');
    Route::get('/filters', [C::class, 'filters'])->name('filters');
    Route::get('/filters/{id}', [C::class, 'loadFilter'])->name('loadFilter');
    Route::get('/schedules', [C::class, 'schedules'])->name('schedules');
    Route::get('/runs/{id}', [C::class, 'runPage'])->name('runPage');
    Route::get('/runs/{id}/export/{format}', [C::class, 'runExport'])->name('runExport');
    Route::get('/costs', [C::class, 'costs'])->name('costs');
    Route::middleware('throttle:30,1')->group(function () {
        foreach (['reports/{code}/filters' => 'saveFilter', 'filters/{id}/delete' => 'deleteFilter', 'reports/{code}/schedules' => 'createSchedule', 'schedules/{id}/update' => 'updateSchedule', 'costs' => 'proposeCost', 'costs/{id}/review' => 'reviewCost'] as $path => $method) {
            Route::post('/'.$path, [C::class, $method])->block()->name($method);
        }
    });
});
Route::get('workspace/{tenantSlug}/vendor/{vendorId}/mis', [C::class, 'vendor'])->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->whereNumber('vendorId')->name('vendor.mis');
Route::get('platform/mis', [C::class, 'platform'])->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.platform:read'])->name('platform.mis');
