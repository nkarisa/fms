<?php

namespace App\Domain\Approvals;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Implemented by any record that must pass through the approval workflow before
 * it becomes valid for financial reporting. The engine is generic; the record
 * supplies its type/entity/amount and the side effect to run once approved.
 */
interface Approvable
{
    /** Workflow record type key, e.g. 'journal'. */
    public function approvalRecordType(): string;

    /** Owning church-location entity id (for routing + scope resolvers). */
    public function approvalEntityId(): ?int;

    /** Amount used to match value-threshold workflow conditions (string, or null). */
    public function approvalAmount(): ?string;

    /** The polymorphic approval request, if one exists. */
    public function approvalRequest(): MorphOne;

    /** Side effect to perform when fully approved (e.g. post the journal). */
    public function onApproved(?User $approver): void;

    /** Optional side effect when rejected. */
    public function onRejected(?User $actor): void;

    /** Optional side effect when returned for correction. */
    public function onReturned(?User $actor): void;
}
