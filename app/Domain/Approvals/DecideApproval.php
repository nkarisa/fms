<?php

namespace App\Domain\Approvals;

use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Records one actor's decision on the current stage and advances the workflow:
 * approve (may satisfy the stage and move on, or finish -> onApproved),
 * reject (stops), or return for correction.
 */
class DecideApproval
{
    public function __construct(private StageActorResolver $actors) {}

    public function approve(ApprovalRequest $request, User $user, ?string $comment = null): ApprovalRequest
    {
        return $this->decide($request, $user, ApprovalAction::DECISION_APPROVE, $comment);
    }

    public function reject(ApprovalRequest $request, User $user, ?string $comment = null): ApprovalRequest
    {
        return $this->decide($request, $user, ApprovalAction::DECISION_REJECT, $comment);
    }

    public function returnForCorrection(ApprovalRequest $request, User $user, ?string $comment = null): ApprovalRequest
    {
        return $this->decide($request, $user, ApprovalAction::DECISION_RETURN, $comment);
    }

    private function decide(ApprovalRequest $request, User $user, string $decision, ?string $comment): ApprovalRequest
    {
        if (! $request->isPending()) {
            throw new ApprovalException('This request is no longer pending.');
        }

        /** @var ApprovalStage $stage */
        $stage = $request->currentStage()->with('actors')->firstOrFail();

        if (! $this->actors->canAct($stage, $request, $user)) {
            throw new ApprovalException('You are not an eligible actor for this stage.');
        }

        if ($decision === ApprovalAction::DECISION_APPROVE && $this->alreadyApproved($request, $stage, $user)) {
            throw new ApprovalException('You have already approved this stage.');
        }

        return DB::transaction(function () use ($request, $user, $decision, $comment, $stage) {
            ApprovalAction::create([
                'approval_request_id' => $request->id,
                'approval_stage_id' => $stage->id,
                'user_id' => $user->id,
                'decision' => $decision,
                'comment' => $comment,
            ]);

            return match ($decision) {
                ApprovalAction::DECISION_REJECT => $this->finish($request, ApprovalRequest::STATUS_REJECTED, fn ($r) => $r->onRejected($user)),
                ApprovalAction::DECISION_RETURN => $this->finish($request, ApprovalRequest::STATUS_RETURNED, fn ($r) => $r->onReturned($user)),
                default => $this->handleApproval($request, $stage, $user),
            };
        });
    }

    private function handleApproval(ApprovalRequest $request, ApprovalStage $stage, User $user): ApprovalRequest
    {
        if (! $this->stageSatisfied($request, $stage)) {
            return $request; // still waiting for more approvals on this stage
        }

        $next = $stage->nextStage();
        if ($next) {
            $request->update([
                'current_stage_id' => $next->id,
                'current_stage_entered_at' => now(),
                'escalated_at' => null, // fresh SLA clock for the new stage
            ]);

            return $request;
        }

        // Final stage cleared — the record is approved; run its side effect.
        $request->update([
            'status' => ApprovalRequest::STATUS_APPROVED,
            'current_stage_id' => null,
            'completed_at' => now(),
        ]);
        $request->approvable->onApproved($user);

        return $request;
    }

    private function stageSatisfied(ApprovalRequest $request, ApprovalStage $stage): bool
    {
        $approverIds = $request->actions()
            ->where('approval_stage_id', $stage->id)
            ->where('decision', ApprovalAction::DECISION_APPROVE)
            ->pluck('user_id')
            ->unique()
            ->all();

        $count = count($approverIds);

        return match ($stage->rule) {
            ApprovalStage::RULE_N_OF_M => $count >= (int) ($stage->quorum ?? 1),
            ApprovalStage::RULE_ALL => $this->allApproved($stage, $request, $approverIds),
            default => $count >= 1, // single
        };
    }

    /**
     * @param  int[]  $approverIds
     */
    private function allApproved(ApprovalStage $stage, ApprovalRequest $request, array $approverIds): bool
    {
        $eligible = $this->actors->eligibleUserIds($stage, $request);

        return $eligible !== [] && empty(array_diff($eligible, $approverIds));
    }

    private function finish(ApprovalRequest $request, string $status, callable $sideEffect): ApprovalRequest
    {
        $request->update(['status' => $status, 'completed_at' => now()]);
        $sideEffect($request->approvable);

        return $request;
    }

    private function alreadyApproved(ApprovalRequest $request, ApprovalStage $stage, User $user): bool
    {
        return $request->actions()
            ->where('approval_stage_id', $stage->id)
            ->where('decision', ApprovalAction::DECISION_APPROVE)
            ->where('user_id', $user->id)
            ->exists();
    }
}
