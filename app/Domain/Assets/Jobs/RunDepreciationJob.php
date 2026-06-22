<?php

namespace App\Domain\Assets\Jobs;

use App\Domain\Assets\RunDepreciationForEntity;
use App\Domain\Async\TracksJobStatus;
use App\Models\Entity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs a depreciation period for an entity on the queue (long-running work),
 * reporting completion via JobStatus so the client can poll (NFR-5).
 */
class RunDepreciationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksJobStatus;

    public int $tries = 1;

    public function __construct(
        string $jobStatusId,
        public int $entityId,
        public string $periodDate,
        public ?int $userId = null,
    ) {
        $this->jobStatusId = $jobStatusId;
    }

    public function handle(RunDepreciationForEntity $action): void
    {
        $status = $this->trackedStatus();
        $status->markProcessing();

        $entity = Entity::findOrFail($this->entityId);
        $summary = $action->handle($entity, $this->periodDate, $this->userId);

        $status->markCompleted($summary);
    }
}
