<?php

namespace App\Domain\Approvals;

use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Models\ApprovalWorkflow;

/**
 * Picks the active workflow version for a record type within an organisation,
 * honouring value-threshold conditions. The most specific matching workflow
 * (highest satisfied min_amount) wins; otherwise the unconditioned one.
 */
class WorkflowResolver
{
    public function resolve(int $organisationId, string $recordType, ?string $amount = null): ApprovalWorkflow
    {
        $candidates = ApprovalWorkflow::query()
            ->where('organisation_id', $organisationId)
            ->where('record_type', $recordType)
            ->where('is_active', true)
            ->get()
            ->filter(fn (ApprovalWorkflow $w) => $this->matches($w, $amount))
            ->sortByDesc(fn (ApprovalWorkflow $w) => (float) ($w->conditions['min_amount'] ?? 0));

        $workflow = $candidates->first();

        if (! $workflow) {
            throw new ApprovalException("No active approval workflow for record type [{$recordType}].");
        }

        if ($workflow->stages()->count() === 0) {
            throw new ApprovalException("Workflow [{$workflow->name}] has no stages.");
        }

        return $workflow;
    }

    private function matches(ApprovalWorkflow $workflow, ?string $amount): bool
    {
        $min = $workflow->conditions['min_amount'] ?? null;

        if ($min === null) {
            return true;
        }

        return $amount !== null && bccomp($amount, (string) $min, 2) >= 0;
    }
}
