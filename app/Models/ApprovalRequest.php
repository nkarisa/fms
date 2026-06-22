<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ApprovalRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_RETURNED = 'returned';

    protected $fillable = [
        'approval_workflow_id', 'approvable_type', 'approvable_id', 'entity_id',
        'originator_id', 'status', 'current_stage_id', 'current_stage_entered_at',
        'escalated_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
            'current_stage_entered_at' => 'datetime',
            'escalated_at' => 'datetime',
        ];
    }

    public function isEscalated(): bool
    {
        return $this->escalated_at !== null;
    }

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'approval_workflow_id');
    }

    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(ApprovalStage::class, 'current_stage_id');
    }

    public function originator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'originator_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** Approvals already recorded on the current stage. */
    public function approvalsOnCurrentStage(): HasMany
    {
        return $this->actions()
            ->where('approval_stage_id', $this->current_stage_id)
            ->where('decision', ApprovalAction::DECISION_APPROVE);
    }
}
