<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\JobStatusResource;
use App\Models\JobStatus;
use Illuminate\Http\Request;

/**
 * Lets a client poll the status/result of a queued long-running job.
 */
class JobStatusController extends Controller
{
    public function show(Request $request, JobStatus $jobStatus): JobStatusResource
    {
        // A user may only view their own jobs (replace with a Policy as RBAC lands).
        abort_unless(
            $jobStatus->user_id === null || $jobStatus->user_id === $request->user()->id,
            403
        );

        return new JobStatusResource($jobStatus);
    }
}
