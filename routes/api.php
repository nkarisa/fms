<?php

use App\Http\Controllers\Api\V1\Approvals\ApprovalDecisionController;
use App\Http\Controllers\Api\V1\Approvals\ApprovalInboxController;
use App\Http\Controllers\Api\V1\Assets\AssetController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Documents\StorageBackendController;
use App\Http\Controllers\Api\V1\Payroll\PayslipDocumentController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\JobStatusController;
use App\Http\Controllers\Api\V1\Payroll\PayrollRunController;
use App\Http\Controllers\Api\V1\Payroll\StatutoryReturnController;
use App\Http\Controllers\Api\V1\Reports\ReportController;
use App\Http\Controllers\Api\V1\Transfers\InterLocationTransferController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — versioned under /api/v1
|--------------------------------------------------------------------------
| The JSON API is the single source of business logic (see CLAUDE.md). The
| React SPA and any other client consume only these endpoints. Keep
| controllers thin: Form Request -> Action -> API Resource.
*/

Route::prefix('v1')->middleware('throttle:api')->name('api.v1.')->group(function () {
    // --- Public ---
    Route::get('/health', [HealthController::class, 'show'])->name('health');
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

    // --- Authenticated ---
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        // Async job status — clients poll this for queued long-running work.
        Route::get('/jobs/{jobStatus}', [JobStatusController::class, 'show'])->name('jobs.show');

        // Approval workflow — the actor's inbox and decisions.
        Route::get('/approvals/inbox', [ApprovalInboxController::class, 'index'])->name('approvals.inbox');
        Route::get('/approvals/{approvalRequest}', [ApprovalInboxController::class, 'show'])->name('approvals.show');
        Route::post('/approvals/{approvalRequest}/approve', [ApprovalDecisionController::class, 'approve'])->name('approvals.approve');
        Route::post('/approvals/{approvalRequest}/reject', [ApprovalDecisionController::class, 'reject'])->name('approvals.reject');
        Route::post('/approvals/{approvalRequest}/return', [ApprovalDecisionController::class, 'returnForCorrection'])->name('approvals.return');

        // IPSAS statements for a single entity (per-entity, transacting currency).
        Route::get('/entities/{entity}/reports/trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial-balance');
        Route::get('/entities/{entity}/reports/financial-performance', [ReportController::class, 'financialPerformance'])->name('reports.financial-performance');
        Route::get('/entities/{entity}/reports/financial-position', [ReportController::class, 'financialPosition'])->name('reports.financial-position');
        Route::post('/entities/{entity}/reports/trial-balance/export', [ReportController::class, 'exportTrialBalance'])->name('reports.trial-balance.export');

        // Consolidated statements for an entity sub-tree, translated to USD (IPSAS 4).
        Route::get('/entities/{entity}/reports/consolidated/financial-performance', [ReportController::class, 'consolidatedPerformance'])->name('reports.consolidated.performance');
        Route::get('/entities/{entity}/reports/consolidated/financial-position', [ReportController::class, 'consolidatedPosition'])->name('reports.consolidated.position');

        // Fixed assets — register, queued depreciation runs, disposals, movement note.
        Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
        Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
        Route::get('/assets/{asset}', [AssetController::class, 'show'])->name('assets.show');
        Route::post('/assets/{asset}/dispose', [AssetController::class, 'dispose'])->name('assets.dispose');
        Route::post('/entities/{entity}/assets/depreciation-run', [AssetController::class, 'depreciationRun'])->name('assets.depreciation-run');
        Route::get('/entities/{entity}/reports/fixed-asset-movement', [ReportController::class, 'fixedAssetMovement'])->name('reports.fixed-asset-movement');

        // Executive dashboard — read-optimised snapshot + queued refresh.
        Route::get('/entities/{entity}/dashboard', [DashboardController::class, 'show'])->name('dashboard.show');
        Route::post('/entities/{entity}/dashboard/refresh', [DashboardController::class, 'refresh'])->name('dashboard.refresh');

        // Documents & pluggable storage backends.
        Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
        Route::get('/storage/backends', [StorageBackendController::class, 'index'])->name('storage.index');
        Route::post('/storage/backends', [StorageBackendController::class, 'store'])->name('storage.store');
        Route::post('/storage/backends/{storageBackendConfig}/activate', [StorageBackendController::class, 'activate'])->name('storage.activate');

        // Payroll — queued runs, payslips, country-configurable statutory returns.
        Route::post('/payslips/{payslip}/document', [PayslipDocumentController::class, 'store'])->name('payslips.document');
        Route::post('/entities/{entity}/payroll-runs', [PayrollRunController::class, 'store'])->name('payroll.run');
        Route::get('/payroll-runs/{payrollRun}', [PayrollRunController::class, 'show'])->name('payroll.show');
        Route::get('/payroll-runs/{payrollRun}/payslips', [PayrollRunController::class, 'payslips'])->name('payroll.payslips');
        Route::get('/payroll-runs/{payrollRun}/statutory-returns/{statutoryReturnDefinition}', [StatutoryReturnController::class, 'generate'])->name('payroll.statutory-return');

        // Inter-location transfers — source initiates, destination accepts/rejects.
        Route::get('/transfers', [InterLocationTransferController::class, 'index'])->name('transfers.index');
        Route::post('/transfers', [InterLocationTransferController::class, 'store'])->name('transfers.store');
        Route::get('/transfers/{interLocationTransfer}', [InterLocationTransferController::class, 'show'])->name('transfers.show');
        Route::post('/transfers/{interLocationTransfer}/accept', [InterLocationTransferController::class, 'accept'])->name('transfers.accept');
        Route::post('/transfers/{interLocationTransfer}/reject', [InterLocationTransferController::class, 'reject'])->name('transfers.reject');
    });
});
