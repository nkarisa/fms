<?php

namespace App\Domain\Approvals;

use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Routes a freshly raised record into its workflow: creates the ApprovalRequest
 * at the first stage (status pending) and logs the submission.
 */
class SubmitForApproval
{
    public function __construct(private WorkflowResolver $resolver) {}

    public function handle(Approvable&Model $record, User $originator): ApprovalRequest
    {
        if ($record->approvalRequest()->exists()) {
            throw new ApprovalException('This record has already been submitted for approval.');
        }

        $entityId = $record->approvalEntityId();
        if ($entityId === null) {
            throw new ApprovalException('An approvable record must belong to an entity.');
        }

        $organisationId = Entity::findOrFail($entityId)->organisation_id;
        $workflow = $this->resolver->resolve($organisationId, $record->approvalRecordType(), $record->approvalAmount());
        $firstStage = $workflow->firstStage();

        return DB::transaction(function () use ($record, $originator, $workflow, $firstStage, $entityId) {
            $request = $record->approvalRequest()->create([
                'approval_workflow_id' => $workflow->id,
                'entity_id' => $entityId,
                'originator_id' => $originator->id,
                'status' => ApprovalRequest::STATUS_PENDING,
                'current_stage_id' => $firstStage->id,
                'current_stage_entered_at' => now(),
            ]);

            ApprovalAction::create([
                'approval_request_id' => $request->id,
                'approval_stage_id' => null,
                'user_id' => $originator->id,
                'decision' => ApprovalAction::DECISION_SUBMIT,
            ]);

            return $request;
        });
    }
}
