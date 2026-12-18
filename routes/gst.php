<?php

use App\Http\Controllers\Web\GstController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/gst')->name('gst.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/reports', [C::class, 'reports'])->name('reports');
    Route::post('/', [C::class, 'create'])->middleware('throttle:10,1')->block()->name('create');
    Route::post('/calculate', [C::class, 'calculate'])->name('calculate');
    Route::post('/{id}/review', [C::class, 'review'])->whereNumber('id')->middleware('throttle:10,1')->block()->name('review');
});
