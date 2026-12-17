<?php

use App\Http\Controllers\Web\TeamController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/team')->name('team.')->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.team:read'])->group(function () {
    Route::get('/', [C::class, 'overview'])->name('overview');
    Route::middleware('jw.team:owner')->group(function () {
        Route::get('/roles', [C::class, 'roles'])->name('roles.index');
        Route::get('/roles/create', [C::class, 'createRole'])->name('roles.create');
        Route::get('/roles/{id}', [C::class, 'showRole'])->whereNumber('id')->name('roles.show');
        Route::get('/members', [C::class, 'members'])->name('members.index');
        Route::get('/members/{id}', [C::class, 'member'])->whereNumber('id')->name('members.show');
        Route::get('/invitations', [C::class, 'invitations'])->name('invitations.index');
        Route::get('/audit', [C::class, 'audit'])->name('audit');
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('/roles', [C::class, 'storeRole'])->block()->name('roles.store');
            Route::post('/roles/{id}', [C::class, 'updateRole'])->whereNumber('id')->block()->name('roles.update');
            Route::post('/roles/{id}/retire', [C::class, 'retireRole'])->whereNumber('id')->block()->name('roles.retire');
            Route::post('/members/{id}', [C::class, 'updateMember'])->whereNumber('id')->block()->name('members.update');
            Route::post('/invitations', [C::class, 'invite'])->block()->name('invitations.store');
            Route::post('/invitations/{id}/resend', [C::class, 'resend'])->whereNumber('id')->block()->name('invitations.resend');
            Route::post('/invitations/{id}/revoke', [C::class, 'revoke'])->whereNumber('id')->block()->name('invitations.revoke');
        });
    });
});
Route::prefix('join/{tenantSlug}/{token}')->where(['token' => '[a-f0-9]{64}'])->middleware(['jw.access', 'throttle:10,1'])->name('team.invite.')->group(function () {
    Route::get('/', [C::class, 'invitation'])->name('show');
    Route::post('/identity', [C::class, 'createIdentity'])->middleware('guest')->block()->name('identity');
    Route::post('/accept', [C::class, 'accept'])->middleware(['auth', 'jw.verified:mfa'])->block()->name('accept');
});
