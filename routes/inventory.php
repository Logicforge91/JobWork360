<?php

use App\Http\Controllers\Web\InventoryController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/inventory')->name('inventory.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}'])->group(function () {
    foreach (['' => 'index', 'create' => 'create', 'units' => 'units', 'batches' => 'batches', 'conversions' => 'conversions', 'locations' => 'locations', 'balances' => 'balances', 'ledger' => 'ledger', 'low' => 'low', 'post' => 'postForm', 'import' => 'importPage', 'export' => 'export'] as $path => $action) {
        Route::get('/'.$path, [C::class, $action])->name($action);
    }
    Route::get('/{id}/edit', [C::class, 'edit'])->name('edit');
    Route::middleware('throttle:30,1')->group(function () {
        foreach (['' => 'save', 'units' => 'unit', 'batches' => 'batch', 'conversions' => 'conversion', 'locations' => 'location', 'post' => 'post', 'import' => 'import'] as $path => $action) {
            Route::post('/'.$path, [C::class, $action])->block()->name($action.'.store');
        }
        Route::post('/{id}/retire', [C::class, 'retire'])->block()->name('retire');
        Route::post('/{id}', [C::class, 'save'])->block()->name('update');
    });
});
