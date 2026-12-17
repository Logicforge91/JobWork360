<?php

use App\Http\Controllers\Web\JobController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/jobs')->name('jobs.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])->where(['id' => '[1-9][0-9]{0,18}', 'revision' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/create', [C::class, 'create'])->name('create');
    Route::get('/{id}', [C::class, 'show'])->name('show');
    Route::get('/{id}/revisions/{revision}', [C::class, 'revision'])->name('revision');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/', [C::class, 'store'])->block()->name('store');
        foreach (['edit', 'line', 'reserve', 'release', 'review'] as $action) {
            Route::post('/{id}/'.$action, [C::class, $action])->block()->name($action);
        }
        Route::post('/{id}/transition/{action}', [C::class, 'transition'])->whereIn('action', ['submit', 'approve', 'reject', 'revise', 'cancel'])->block()->name('transition');
    });
});
Route::prefix('workspace/{tenantSlug}/vendor/{vendorId}/jobs/{id}')->name('vendor.jobs.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.vendor', 'throttle:20,1'])->where(['vendorId' => '[1-9][0-9]{0,18}', 'id' => '[1-9][0-9]{0,18}'])->group(function () {
    Route::post('/decision', [C::class, 'vendorDecision'])->block()->name('decision');
    Route::post('/progress', [C::class, 'vendorProgress'])->block()->name('progress');
});
