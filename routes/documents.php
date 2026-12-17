<?php

use App\Http\Controllers\Web\ComplianceController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/compliance')->name('compliance.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/audit', [C::class, 'audit'])->name('audit');
    Route::get('/{id}', [C::class, 'show'])->whereNumber('id')->name('show');
    Route::get('/{id}/versions/{version}/download', [C::class, 'download'])->whereNumber(['id', 'version'])->name('download');
    Route::post('/', [C::class, 'create'])->middleware('throttle:10,1')->block()->name('create');
    Route::post('/{id}/versions', [C::class, 'upload'])->whereNumber('id')->middleware('throttle:10,1')->block()->name('upload');
    Route::post('/{id}/versions/{version}/review', [C::class, 'review'])->whereNumber(['id', 'version'])->middleware('throttle:10,1')->block()->name('review');
});
