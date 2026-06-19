<?php

namespace App\Http\Controllers\Api\V1\Approvals;

use App\Domain\Approvals\StageActorResolver;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The current user's approvals inbox: pending requests awaiting a decision the
 * user is eligible to make (FR-APR-10).
 */
class ApprovalInboxController extends Controller
{
    public function __construct(private StageActorResolver $actors) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $pending = ApprovalRequest::query()
            ->where('status', ApprovalRequest::STATUS_PENDING)
            ->with(['currentStage.actors', 'originator'])
            ->latest()
            ->get()
            ->filter(fn (ApprovalRequest $r) => $r->currentStage
                && $this->actors->canAct($r->currentStage, $r, $user))
            ->values();

        return ApprovalRequestResource::collection($pending);
    }

    public function show(Request $request, ApprovalRequest $approvalRequest): ApprovalRequestResource
    {
        $approvalRequest->load(['currentStage', 'originator', 'actions.user']);

        return new ApprovalRequestResource($approvalRequest);
    }
}
