<?php

use App\Http\Controllers\Web\ReconciliationController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/reconciliation')->name('reconciliation.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}', 'action' => '[1-9][0-9]{0,18}', 'closure' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/{id}', [C::class, 'show'])->name('show');
    Route::get('/{id}/export', [C::class, 'export'])->name('export');
    Route::get('/{id}/closure/{closure}/print', [C::class, 'printClosure'])->name('printClosure');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/{id}/actions', [C::class, 'propose'])->block()->name('propose');
        Route::post('/{id}/actions/{action}/review', [C::class, 'review'])->block()->name('review');
        Route::post('/{id}/closure', [C::class, 'requestClosure'])->block()->name('requestClosure');
        Route::post('/{id}/closure/{closure}/review', [C::class, 'reviewClosure'])->block()->name('reviewClosure');
    });
});
Route::get('workspace/{tenantSlug}/vendor/{vendorId}/reconciliation', [C::class, 'vendorStatus'])->where('vendorId', '[1-9][0-9]{0,18}')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->name('vendor.reconciliation');
