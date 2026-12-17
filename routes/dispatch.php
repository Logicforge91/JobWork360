<?php

use App\Http\Controllers\Web\DispatchController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/dispatch')->name('dispatch.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/create', [C::class, 'create'])->name('create');
    Route::get('/custody', [C::class, 'custody'])->name('custody');
    Route::get('/{id}', [C::class, 'show'])->name('show');
    Route::get('/{id}/challan', [C::class, 'challan'])->name('challan');
    Route::get('/{id}/download', [C::class, 'download'])->name('download');
    Route::get('/{id}/qr', [C::class, 'qr'])->name('qr');
    Route::get('/{id}/barcode', [C::class, 'barcode'])->name('barcode');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/', [C::class, 'store'])->block()->name('store');
        foreach (['edit', 'allocate', 'remove', 'cancel', 'post', 'review'] as $action) {
            Route::post('/{id}/'.$action, [C::class, $action])->block()->name($action);
        }
    });
});

Route::get('workspace/{tenantSlug}/vendor/{vendorId}/custody', [C::class, 'vendorCustody'])->where(['vendorId' => '[1-9][0-9]{0,18}'])->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->name('vendor.custody');
