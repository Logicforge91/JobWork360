<?php

use App\Http\Controllers\Web\ComplianceController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspace/{tenantSlug}/compliance')
    ->name('compliance.')
    ->middleware(['jw.access', 'auth', 'jw.verified:mfa', 'jw.manufacturer'])
    ->group(function (): void {
        Route::get('/', [ComplianceController::class, 'index'])->name('index');
        Route::get('/audit', [ComplianceController::class, 'audit'])->name('audit');
        Route::get('/{id}', [ComplianceController::class, 'show'])
            ->whereNumber('id')
            ->name('show');
        Route::get('/{id}/versions/{version}/download', [ComplianceController::class, 'download'])
            ->whereNumber(['id', 'version'])
            ->name('download');
        Route::post('/', [ComplianceController::class, 'create'])
            ->middleware('throttle:10,1')
            ->block()
            ->name('create');
        Route::post('/{id}/versions', [ComplianceController::class, 'upload'])
            ->whereNumber('id')
            ->middleware('throttle:10,1')
            ->block()
            ->name('upload');
        Route::post('/{id}/versions/{version}/review', [ComplianceController::class, 'review'])
            ->whereNumber(['id', 'version'])
            ->middleware('throttle:10,1')
            ->block()
            ->name('review');
    });
