<?php

namespace App\Domain\Dashboard\Jobs;

use App\Domain\Async\TracksJobStatus;
use App\Domain\Dashboard\BuildDashboardSnapshot;
use App\Models\Entity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Refreshes an entity's dashboard snapshot on the queue (heavy aggregates off
 * the request cycle — §3.8 / NFR-5).
 */
class RefreshDashboardJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksJobStatus;

    public int $tries = 1;

    public function __construct(string $jobStatusId, public int $entityId, public ?string $asOf = null)
    {
        $this->jobStatusId = $jobStatusId;
    }

    public function handle(BuildDashboardSnapshot $action): void
    {
        $status = $this->trackedStatus();
        $status->markProcessing();

        $snapshot = $action->forEntity(Entity::findOrFail($this->entityId), $this->asOf);

        $status->markCompleted(['snapshot_id' => $snapshot->id, 'as_of' => $snapshot->as_of->toDateString()]);
    }
}
