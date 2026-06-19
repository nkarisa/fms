<?php

namespace App\Domain\Approvals;

use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Default Approvable wiring for an Eloquent model. Provides the morph relation
 * and sensible defaults; the model overrides approvalRecordType() and
 * onApproved() (and optionally onRejected/onReturned).
 */
trait HasApprovals
{
    public function approvalRequest(): MorphOne
    {
        return $this->morphOne(ApprovalRequest::class, 'approvable');
    }

    public function approvalEntityId(): ?int
    {
        return $this->entity_id ?? null;
    }

    public function approvalAmount(): ?string
    {
        return null;
    }

    public function isApproved(): bool
    {
        return $this->approvalRequest?->isApproved() ?? false;
    }

    public function isAwaitingApproval(): bool
    {
        return $this->approvalRequest?->isPending() ?? false;
    }

    public function onRejected(?User $actor): void
    {
        // no-op by default
    }

    public function onReturned(?User $actor): void
    {
        // no-op by default
    }
}
