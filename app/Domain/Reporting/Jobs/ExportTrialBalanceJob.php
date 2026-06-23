<?php

namespace App\Domain\Reporting\Jobs;

use App\Domain\Async\TracksJobStatus;
use App\Domain\Reporting\ExportTrialBalance;
use App\Models\Entity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Builds a trial-balance export on the queue and stores it on the document
 * backend; the result handle carries the document id to download (NFR-5).
 */
class ExportTrialBalanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksJobStatus;

    public int $tries = 1;

    public function __construct(string $jobStatusId, public int $entityId, public ?string $asOf = null, public string $format = ExportTrialBalance::FORMAT_CSV, public ?int $userId = null)
    {
        $this->jobStatusId = $jobStatusId;
    }

    public function handle(ExportTrialBalance $action): void
    {
        $status = $this->trackedStatus();
        $status->markProcessing();

        $document = $action->handle(Entity::findOrFail($this->entityId), $this->asOf, $this->format, $this->userId);

        $status->markCompleted(['document_id' => $document->id, 'download' => "/api/v1/documents/{$document->id}/download"]);
    }
}
