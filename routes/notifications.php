<?php

use App\Http\Controllers\Web\NotificationController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/notification-center')->name('notify.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'inbox'])->name('inbox');
    Route::get('/templates', [C::class, 'templates'])->name('templates');
    Route::get('/poll', [C::class, 'poll'])->name('poll');
    Route::get('/rules', [C::class, 'rules'])->name('rules');
    Route::get('/deliveries', [C::class, 'deliveries'])->name('deliveries');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/{id}/read', [C::class, 'read'])->name('read')->block();
        Route::post('/preference', [C::class, 'preference'])->name('preference')->block();
        Route::post('/templates', [C::class, 'createTemplate'])->name('createTemplate')->block();
        Route::post('/rules', [C::class, 'createRule'])->name('createRule')->block();
        Route::post('/rules/{id}/toggle', [C::class, 'toggle'])->name('toggle')->block();
        Route::post('/deliveries/{id}/retry', [C::class, 'retry'])->name('retry')->block();
    });
});
Route::prefix('workspace/{tenantSlug}/vendor/{vendorId}/notification-center')->name('vendor.notify.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor'])->where(['vendorId' => '[1-9][0-9]{0,18}', 'id' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'inbox'])->name('inbox');
    Route::get('/poll', [C::class, 'poll'])->name('poll');
    Route::post('/{id}/read', [C::class, 'read'])->middleware('throttle:30,1')->block()->name('read');
    Route::post('/preference', [C::class, 'preference'])->middleware('throttle:10,1')->block()->name('preference');
});
