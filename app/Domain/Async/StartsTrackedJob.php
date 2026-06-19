<?php

namespace App\Domain\Async;

use App\Models\JobStatus;

/**
 * Helper for controllers/actions: create a JobStatus record and dispatch a
 * tracked job in one call. Returns the JobStatus so the API can hand the client
 * a polling handle.
 *
 *   $status = StartsTrackedJob::run(
 *       type: 'payroll.run',
 *       userId: $request->user()->id,
 *       job: fn (string $id) => new RunPayrollJob($id, $payrollRunId),
 *   );
 *
 * The job factory receives the new JobStatus id, which it should store on the
 * job (via the TracksJobStatus trait) so the worker can update progress/result.
 */
class StartsTrackedJob
{
    /**
     * @param  callable(string $jobStatusId): object  $job  factory returning the queued job
     */
    public static function run(string $type, ?int $userId, callable $job, ?array $payload = null): JobStatus
    {
        $status = JobStatus::create([
            'type' => $type,
            'user_id' => $userId,
            'status' => JobStatus::STATUS_QUEUED,
            'payload' => $payload,
        ]);

        dispatch($job($status->id));

        return $status;
    }
}
