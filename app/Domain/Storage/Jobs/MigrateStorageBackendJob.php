<?php

namespace App\Domain\Storage\Jobs;

use App\Domain\Async\TracksJobStatus;
use App\Domain\Storage\MigrateStorageBackend;
use App\Models\StorageBackendConfig;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs the (resumable) backend file migration on the queue and reports the
 * summary via JobStatus (NFR-5).
 */
class MigrateStorageBackendJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksJobStatus;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(string $jobStatusId, public int $targetConfigId)
    {
        $this->jobStatusId = $jobStatusId;
    }

    public function handle(MigrateStorageBackend $action): void
    {
        $status = $this->trackedStatus();
        $status->markProcessing();

        $summary = $action->handle(StorageBackendConfig::findOrFail($this->targetConfigId));

        $status->markCompleted($summary);
    }
}
