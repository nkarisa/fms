<?php

namespace App\Domain\Payroll\Jobs;

use App\Domain\Async\TracksJobStatus;
use App\Domain\Payroll\RunPayroll;
use App\Domain\Payroll\RunPayrollData;
use App\Models\Entity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs payroll for an entity/period on the queue, reporting completion via
 * JobStatus (NFR-5).
 */
class RunPayrollJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksJobStatus;

    public int $tries = 1;

    public function __construct(
        string $jobStatusId,
        public int $entityId,
        public string $periodDate,
        public int $salariesExpenseAccountId,
        public int $netPayPayableAccountId,
        public ?int $userId = null,
    ) {
        $this->jobStatusId = $jobStatusId;
    }

    public function handle(RunPayroll $action): void
    {
        $status = $this->trackedStatus();
        $status->markProcessing();

        $run = $action->handle(new RunPayrollData(
            entity: Entity::findOrFail($this->entityId),
            periodDate: $this->periodDate,
            salariesExpenseAccountId: $this->salariesExpenseAccountId,
            netPayPayableAccountId: $this->netPayPayableAccountId,
            userId: $this->userId,
        ));

        $status->markCompleted([
            'payroll_run_id' => $run->id,
            'total_net_pay' => (string) $run->total_net_pay,
        ]);
    }
}
