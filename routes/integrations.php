<?php

use App\Http\Controllers\Web\IntegrationController as W;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/integrations')->name('integrations.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->group(function () {
    Route::get('/', [W::class, 'index'])->name('index');
    Route::post('/tokens', [W::class, 'create'])->middleware('throttle:10,1')->block()->name('tokens.create');
    Route::post('/tokens/{id}/revoke', [W::class, 'revoke'])->whereNumber('id')->middleware('throttle:20,1')->block()->name('tokens.revoke');
});
