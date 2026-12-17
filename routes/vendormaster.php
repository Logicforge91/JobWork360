<?php

use App\Http\Controllers\Web\VendorMasterController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/vendors')->name('vendormaster.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}', 'contact' => '[1-9][0-9]{0,18}', 'rate' => '[1-9][0-9]{0,18}', 'document' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/create', [C::class, 'create'])->name('create');
    Route::get('/processes', [C::class, 'processes'])->name('processes');
    Route::get('/audit', [C::class, 'audit'])->name('audit');
    Route::get('/import', [C::class, 'importPage'])->name('import');
    Route::get('/template', [C::class, 'template'])->name('template');
    Route::get('/export', [C::class, 'export'])->name('export');
    Route::get('/{id}', [C::class, 'show'])->name('show');
    Route::get('/{id}/edit', [C::class, 'edit'])->name('edit');
    Route::get('/{id}/contacts', [C::class, 'contacts'])->name('contacts');
    Route::get('/{id}/capabilities', [C::class, 'capabilities'])->name('capabilities');
    Route::get('/{id}/rates', [C::class, 'rates'])->name('rates');
    Route::get('/{id}/documents', [C::class, 'documents'])->name('documents');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/', [C::class, 'store'])->block()->name('store');
        Route::post('/processes', [C::class, 'process'])->block()->name('process.store');
        Route::post('/import', [C::class, 'import'])->block()->name('import.store');
        Route::post('/{id}', [C::class, 'update'])->block()->name('update');
        Route::post('/{id}/status', [C::class, 'status'])->block()->name('status');
        Route::post('/{id}/contacts', [C::class, 'contact'])->block()->name('contact.store');
        Route::post('/{id}/contacts/{contact}', [C::class, 'contact'])->block()->name('contact.update');
        Route::post('/{id}/capabilities', [C::class, 'capability'])->block()->name('capability.store');
        Route::post('/{id}/rates', [C::class, 'rate'])->block()->name('rate.store');
        Route::post('/{id}/rates/{rate}/transition', [C::class, 'transition'])->block()->name('rate.transition');
        Route::post('/{id}/rates/{rate}/close', [C::class, 'closeRate'])->block()->name('rate.close');
        Route::post('/{id}/documents', [C::class, 'document'])->block()->name('document.store');
        Route::post('/{id}/documents/{document}/retire', [C::class, 'retireDocument'])->block()->name('document.retire');
    });
});
