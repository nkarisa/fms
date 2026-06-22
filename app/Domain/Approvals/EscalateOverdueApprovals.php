<?php

namespace App\Domain\Approvals;

use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use Illuminate\Support\Carbon;

/**
 * Escalates pending approval requests whose current stage has breached its SLA
 * (FR-APR-9). Marks them escalated and logs an immutable escalation action; the
 * stage's escalation role then becomes eligible to act. Idempotent — an
 * already-escalated request is not escalated again until it advances.
 */
class EscalateOverdueApprovals
{
    public function handle(?Carbon $now = null): int
    {
        $now ??= now();
        $escalated = 0;

        ApprovalRequest::query()
            ->where('status', ApprovalRequest::STATUS_PENDING)
            ->whereNull('escalated_at')
            ->whereNotNull('current_stage_entered_at')
            ->with('currentStage')
            ->each(function (ApprovalRequest $request) use ($now, &$escalated) {
                $stage = $request->currentStage;
                if (! $stage || ! $stage->escalation_hours) {
                    return;
                }

                $deadline = $request->current_stage_entered_at->copy()->addHours($stage->escalation_hours);
                if ($now->lessThan($deadline)) {
                    return;
                }

                $request->update(['escalated_at' => $now]);
                ApprovalAction::create([
                    'approval_request_id' => $request->id,
                    'approval_stage_id' => $stage->id,
                    'user_id' => null,
                    'decision' => ApprovalAction::DECISION_ESCALATE,
                    'comment' => "SLA breached after {$stage->escalation_hours}h on stage {$stage->name}.",
                ]);
                $escalated++;
            });

        return $escalated;
    }
}
