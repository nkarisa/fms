<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domain\Async\StartsTrackedJob;
use App\Domain\Storage\Jobs\MigrateStorageBackendJob;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\JobStatusResource;
use App\Models\StorageBackendConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StorageBackendController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => StorageBackendConfig::query()
                ->get(['id', 'name', 'driver', 'is_active'])
                ->toArray(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'driver' => ['required', Rule::in(['local', 's3', 'gcs', 'dropbox', 'google_drive'])],
            'settings' => ['nullable', 'array'],
        ]);

        $config = StorageBackendConfig::create($data + ['is_active' => false]);

        return response()->json(['data' => ['id' => $config->id, 'name' => $config->name]], 201);
    }

    /**
     * Switch the active backend, queuing the (resumable) file migration. Returns
     * a job handle to poll (NFR-5 / FR-DOC-2a).
     */
    public function activate(Request $request, StorageBackendConfig $storageBackendConfig): JsonResponse
    {
        $status = StartsTrackedJob::run(
            type: 'storage.migrate',
            userId: $request->user()->id,
            payload: ['target_config_id' => $storageBackendConfig->id],
            job: fn (string $id) => new MigrateStorageBackendJob($id, $storageBackendConfig->id),
        );

        return (new JobStatusResource($status))->response()->setStatusCode(202);
    }
}
