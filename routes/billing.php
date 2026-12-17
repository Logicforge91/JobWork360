<?php

use App\Http\Controllers\Web\BillingController as C;
use Illuminate\Support\Facades\Route;

$common = function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/export', [C::class, 'export'])->name('export');
    Route::get('/{id}', [C::class, 'show'])->name('show');
    Route::get('/{id}/print', [C::class, 'printRecord'])->name('printRecord');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/', [C::class, 'create'])->block()->name('create');
        foreach (['lines' => 'addLine', 'lines/remove' => 'removeLine', 'submit' => 'submit', 'cancel' => 'cancel'] as $path => $method) {
            Route::post('/{id}/'.$path, [C::class, $method])->block()->name($method);
        }
    });
};
Route::prefix('workspace/{tenantSlug}/billing')->name('billing.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}', 'record' => '[1-9][0-9]{0,18}'])->group(function () use ($common) {
    Route::get('/eligibility', [C::class, 'eligibility'])->name('eligibility');
    Route::get('/eligibility/{id}', [C::class, 'eligibilityJob'])->name('eligibilityJob');
    Route::get('/tax', [C::class, 'taxes'])->name('taxes');
    Route::get('/vendor-grants', [C::class, 'grants'])->name('grants');
    Route::middleware('throttle:30,1')->group(function () {
        foreach (['eligibility/{id}/source' => 'proposeSource', 'eligibility/{id}/source/{record}/review' => 'reviewSource', 'tax' => 'proposeTax', 'tax/{id}/review' => 'reviewTax', 'vendor-grants' => 'grantVendor', '{id}/match' => 'matchInvoice', '{id}/review' => 'reviewInvoice', '{id}/notes' => 'proposeNote', '{id}/notes/{record}/review' => 'reviewNote', '{id}/payments' => 'proposePayment', '{id}/payments/{record}/review' => 'reviewPayment'] as $path => $method) {
            Route::post('/'.$path, [C::class, $method])->block()->name($method);
        }
    });
    $common();
});
Route::prefix('workspace/{tenantSlug}/vendor/{vendorId}/billing')->name('vendor.billing.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->where(['vendorId' => '[1-9][0-9]{0,18}', 'id' => '[1-9][0-9]{0,18}'])->group($common);
