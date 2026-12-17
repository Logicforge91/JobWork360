<?php

use App\Http\Controllers\Web\ReceiptController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/receipts')->name('receipts.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/hold', [C::class, 'hold'])->name('hold');
    Route::get('/requests', [C::class, 'requests'])->name('requests');
    Route::get('/create/{id}', [C::class, 'create'])->name('create');
    Route::get('/templates', [C::class, 'templates'])->name('templates');
    Route::get('/{id}', [C::class, 'show'])->name('show');
    Route::get('/{id}/grn', [C::class, 'grn'])->name('grn');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/', [C::class, 'store'])->block()->name('store');
        Route::post('/templates', [C::class, 'template'])->block()->name('template');
        Route::post('/templates/{id}/approve', [C::class, 'approveTemplate'])->block()->name('approveTemplate');
        Route::post('/defects', [C::class, 'defect'])->block()->name('defect');
        foreach (['edit', 'cancel', 'post', 'assign', 'inspect', 'approveQc', 'proposeAction', 'reviewAction'] as $action) {
            Route::post('/{id}/'.$action, [C::class, $action])->block()->name($action);
        }
    });
});
Route::prefix('workspace/{tenantSlug}/vendor/{vendorId}/returns')->name('vendor.returns.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->where(['vendorId' => '[1-9][0-9]{0,18}', 'id' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'vendorReturns'])->name('index');
    Route::post('/', [C::class, 'vendorStore'])->middleware('throttle:30,1')->block()->name('store');
    Route::post('/{id}/cancel', [C::class, 'vendorCancel'])->middleware('throttle:30,1')->block()->name('cancel');
});
