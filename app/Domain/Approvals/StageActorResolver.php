<?php

namespace App\Domain\Approvals;

use App\Models\ApprovalDelegation;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStage;
use App\Models\ApprovalStageActor;
use App\Models\User;

/**
 * Resolves the set of users eligible to act on a stage — the union of directly
 * assigned users, role holders, and scope-resolver results (FR-APR-4) — and
 * enforces segregation of duties (FR-APR-8).
 */
class StageActorResolver
{
    public function __construct(private ScopeResolverRegistry $scopes) {}

    /**
     * @return int[]
     */
    public function eligibleUserIds(ApprovalStage $stage, ApprovalRequest $request): array
    {
        $ids = [];

        foreach ($stage->actors as $actor) {
            $ids = array_merge($ids, $this->idsForActor($actor, $request));
        }

        // Once escalated, the stage's escalation role can also act (FR-APR-9).
        if ($request->isEscalated() && $stage->escalate_to_role) {
            $ids = array_merge($ids, User::role($stage->escalate_to_role)->pluck('id')->all());
        }

        $ids = array_merge($ids, $this->activeDelegatesOf($ids));

        return array_values(array_unique($ids));
    }

    /**
     * Delegates currently holding delegated authority from any eligible actor
     * (FR-APR-9) are eligible too.
     *
     * @param  int[]  $delegatorIds
     * @return int[]
     */
    private function activeDelegatesOf(array $delegatorIds): array
    {
        if ($delegatorIds === []) {
            return [];
        }

        return ApprovalDelegation::active()
            ->whereIn('delegator_id', $delegatorIds)
            ->pluck('delegate_id')
            ->all();
    }

    public function canAct(ApprovalStage $stage, ApprovalRequest $request, User $user): bool
    {
        if (! in_array($user->id, $this->eligibleUserIds($stage, $request), true)) {
            return false;
        }

        // Segregation of duties: the originator cannot approve their own record
        // unless the stage explicitly allows it.
        if (! $stage->allow_self_approval && $request->originator_id === $user->id) {
            return false;
        }

        return true;
    }

    /**
     * @return int[]
     */
    private function idsForActor(ApprovalStageActor $actor, ApprovalRequest $request): array
    {
        return match ($actor->actor_type) {
            ApprovalStageActor::TYPE_USER => [(int) $actor->actor_value],
            ApprovalStageActor::TYPE_ROLE => User::role($actor->actor_value)->pluck('id')->all(),
            ApprovalStageActor::TYPE_SCOPE => $this->scopes->resolve($actor->actor_value, $request),
            default => [],
        };
    }
}
