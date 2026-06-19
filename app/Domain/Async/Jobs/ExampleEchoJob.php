<?php

namespace App\Domain\Async\Jobs;

use App\Domain\Async\TracksJobStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Reference implementation of the tracked async pattern. Real long-running jobs
 * (payroll, depreciation, exports...) follow this same shape: mark processing,
 * do work (optionally report progress), mark completed — failures are captured
 * automatically by TracksJobStatus::failed().
 *
 * This demo job exists to exercise the pattern and its test; delete once real
 * jobs land.
 */
class ExampleEchoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksJobStatus;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(string $jobStatusId, public string $message)
    {
        $this->jobStatusId = $jobStatusId;
    }

    public function handle(): void
    {
        $status = $this->trackedStatus();
        $status->markProcessing();

        // ...real work would happen here, calling $status->setProgress(...)...

        $status->markCompleted(['echo' => $this->message]);
    }
}
