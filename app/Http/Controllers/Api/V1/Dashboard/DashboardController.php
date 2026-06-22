<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Domain\Async\StartsTrackedJob;
use App\Domain\Dashboard\Jobs\RefreshDashboardJob;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\JobStatusResource;
use App\Models\DashboardSnapshot;
use App\Models\Entity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Serve the latest read-optimised snapshot for the entity. */
    public function show(Entity $entity): JsonResponse
    {
        $snapshot = DashboardSnapshot::where('entity_id', $entity->id)
            ->where('scope', DashboardSnapshot::SCOPE_ENTITY)
            ->first();

        if (! $snapshot) {
            return response()->json(['data' => null, 'message' => 'No snapshot yet; trigger a refresh.'], 404);
        }

        return response()->json([
            'data' => [
                'entity_id' => $snapshot->entity_id,
                'currency' => $snapshot->currency_code,
                'as_of' => $snapshot->as_of->toDateString(),
                'generated_at' => $snapshot->generated_at?->toIso8601String(),
                'metrics' => $snapshot->metrics,
            ],
        ]);
    }

    /** Queue a snapshot refresh, returning a job handle (NFR-5). */
    public function refresh(Request $request, Entity $entity): JsonResponse
    {
        $data = $request->validate(['as_of' => ['nullable', 'date']]);

        $status = StartsTrackedJob::run(
            type: 'dashboard.refresh',
            userId: $request->user()->id,
            payload: ['entity_id' => $entity->id],
            job: fn (string $id) => new RefreshDashboardJob($id, $entity->id, $data['as_of'] ?? null),
        );

        return (new JobStatusResource($status))->response()->setStatusCode(202);
    }
}
