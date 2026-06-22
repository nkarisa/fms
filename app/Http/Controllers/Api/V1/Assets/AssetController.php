<?php

namespace App\Http\Controllers\Api\V1\Assets;

use App\Domain\Assets\DisposeAsset;
use App\Domain\Assets\Jobs\RunDepreciationJob;
use App\Domain\Async\StartsTrackedJob;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Assets\DisposeAssetRequest;
use App\Http\Requests\Api\V1\Assets\StoreAssetRequest;
use App\Http\Resources\V1\AssetResource;
use App\Http\Resources\V1\JobStatusResource;
use App\Models\Asset;
use App\Models\Entity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AssetController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $assets = Asset::query()
            ->when($request->filled('entity_id'), fn ($q) => $q->where('entity_id', $request->integer('entity_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(25);

        return AssetResource::collection($assets);
    }

    public function store(StoreAssetRequest $request): JsonResponse
    {
        $asset = Asset::create($request->validated());

        return (new AssetResource($asset))->response()->setStatusCode(201);
    }

    public function show(Asset $asset): AssetResource
    {
        return new AssetResource($asset);
    }

    /**
     * Queue a depreciation run for every active asset in the entity, returning a
     * job handle the client polls (long-running work — NFR-5).
     */
    public function depreciationRun(Request $request, Entity $entity): JsonResponse
    {
        $data = $request->validate(['period_date' => ['required', 'date']]);
        $userId = $request->user()->id;

        $status = StartsTrackedJob::run(
            type: 'depreciation.run',
            userId: $userId,
            payload: ['entity_id' => $entity->id, 'period_date' => $data['period_date']],
            job: fn (string $id) => new RunDepreciationJob($id, $entity->id, $data['period_date'], $userId),
        );

        return (new JobStatusResource($status))->response()->setStatusCode(202);
    }

    public function dispose(DisposeAssetRequest $request, Asset $asset, DisposeAsset $dispose): JsonResponse
    {
        $data = $request->validated();

        try {
            $result = $dispose->handle(
                $asset,
                $data['disposal_date'],
                (string) $data['proceeds'],
                $data['proceeds_account_id'],
                $data['gain_loss_account_id'],
                $request->user(),
            );
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['asset' => [$e->getMessage()]]);
        }

        return response()->json([
            'data' => [
                'asset' => new AssetResource($asset->fresh()),
                'gain_loss' => $result['gain_loss'],
                'journal_id' => $result['journal_id'],
            ],
        ]);
    }
}
