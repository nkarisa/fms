<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Domain\Assets\FixedAssetMovementSchedule;
use App\Domain\Async\StartsTrackedJob;
use App\Domain\Reporting\ConsolidatedStatements;
use App\Domain\Reporting\Jobs\ExportTrialBalanceJob;
use App\Domain\Reporting\ReportPeriod;
use App\Domain\Reporting\StatementOfFinancialPerformance;
use App\Domain\Reporting\StatementOfFinancialPosition;
use App\Domain\Reporting\TrialBalance;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\JobStatusResource;
use App\Models\Entity;
use App\Models\FiscalYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * IPSAS statements for a single church-location entity (per-entity, in its
 * transacting currency). Consolidated/USD variants arrive with Phase 3b-2.
 */
class ReportController extends Controller
{
    public function trialBalance(Request $request, Entity $entity, TrialBalance $report): JsonResponse
    {
        $period = $this->resolvePeriod($request, $entity);

        return response()->json(['data' => $report->for([$entity->id], $period)]);
    }

    public function financialPerformance(Request $request, Entity $entity, StatementOfFinancialPerformance $report): JsonResponse
    {
        $fiscalYear = $this->fiscalYear($request, $entity);

        return response()->json([
            'data' => $report->for([$entity->id], ReportPeriod::fiscalYear($fiscalYear)),
        ]);
    }

    public function financialPosition(Request $request, Entity $entity, StatementOfFinancialPosition $report): JsonResponse
    {
        $data = $request->validate(['as_of' => ['required', 'date']]);

        return response()->json([
            'data' => $report->for([$entity->id], $data['as_of']),
        ]);
    }

    public function consolidatedPerformance(Request $request, Entity $entity, ConsolidatedStatements $report): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
        ]);

        return response()->json([
            'data' => $report->financialPerformance($entity, $data['start'], $data['end']),
        ]);
    }

    public function consolidatedPosition(Request $request, Entity $entity, ConsolidatedStatements $report): JsonResponse
    {
        $data = $request->validate(['as_of' => ['required', 'date']]);

        return response()->json([
            'data' => $report->financialPosition($entity, $data['as_of']),
        ]);
    }

    public function fixedAssetMovement(Request $request, Entity $entity, FixedAssetMovementSchedule $report): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
        ]);

        return response()->json([
            'data' => $report->for($entity->id, $data['start'], $data['end']),
        ]);
    }

    /** Queue a trial-balance export (CSV or PDF) to the document backend (NFR-5). */
    public function exportTrialBalance(Request $request, Entity $entity): JsonResponse
    {
        $data = $request->validate([
            'as_of' => ['nullable', 'date'],
            'format' => ['nullable', 'in:csv,pdf'],
        ]);
        $userId = $request->user()->id;
        $format = $data['format'] ?? 'csv';

        $status = StartsTrackedJob::run(
            type: 'report.export.trial_balance',
            userId: $userId,
            payload: ['entity_id' => $entity->id, 'format' => $format],
            job: fn (string $id) => new ExportTrialBalanceJob($id, $entity->id, $data['as_of'] ?? null, $format, $userId),
        );

        return (new JobStatusResource($status))->response()->setStatusCode(202);
    }

    private function resolvePeriod(Request $request, Entity $entity): ReportPeriod
    {
        $data = $request->validate([
            'fiscal_year_id' => ['nullable', 'integer'],
            'as_of' => ['nullable', 'date'],
        ]);

        if (! empty($data['fiscal_year_id'])) {
            return ReportPeriod::fiscalYear($this->fiscalYear($request, $entity));
        }

        if (! empty($data['as_of'])) {
            return ReportPeriod::asOf($data['as_of']);
        }

        return ReportPeriod::all();
    }

    private function fiscalYear(Request $request, Entity $entity): FiscalYear
    {
        $request->validate(['fiscal_year_id' => ['required', 'integer']]);

        return FiscalYear::where('entity_id', $entity->id)
            ->findOrFail($request->integer('fiscal_year_id'));
    }
}
