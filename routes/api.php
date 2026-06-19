<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\JobStatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — versioned under /api/v1
|--------------------------------------------------------------------------
| The JSON API is the single source of business logic (see CLAUDE.md). The
| React SPA and any other client consume only these endpoints. Keep
| controllers thin: Form Request -> Action -> API Resource.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    // --- Public ---
    Route::get('/health', [HealthController::class, 'show'])->name('health');
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

    // --- Authenticated ---
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        // Async job status — clients poll this for queued long-running work.
        Route::get('/jobs/{jobStatus}', [JobStatusController::class, 'show'])->name('jobs.show');
    });
});
