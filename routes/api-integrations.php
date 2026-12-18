<?php

use App\Http\Controllers\Api\IntegrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/workspaces/{tenantSlug}')->middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::get('/jobs', [IntegrationController::class, 'jobs']);
    Route::post('/integration-messages', [IntegrationController::class, 'ingest']);
});
