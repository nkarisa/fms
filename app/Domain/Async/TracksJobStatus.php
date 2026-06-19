<?php

namespace App\Domain\Async;

use App\Models\JobStatus;
use Throwable;

/**
 * Mix into a queued Job to give it a JobStatus the client can poll.
 *
 * Usage in a job's handle():
 *   $this->trackedStatus()->markProcessing();
 *   ...do work, optionally ->setProgress(50)...
 *   $this->trackedStatus()->markCompleted(['file' => $path]);
 *
 * The job must expose a public string $jobStatusId property (set at dispatch
 * time via JobStatus::start()). failed() reports the throwable onto the record.
 */
trait TracksJobStatus
{
    public string $jobStatusId;

    public function trackedStatus(): JobStatus
    {
        return JobStatus::findOrFail($this->jobStatusId);
    }

    /**
     * Laravel calls this automatically when the job ultimately fails.
     */
    public function failed(?Throwable $e): void
    {
        JobStatus::whereKey($this->jobStatusId)->first()
            ?->markFailed($e?->getMessage() ?? 'Job failed.');
    }
}
