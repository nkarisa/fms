<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One immutable decision in the approval log. No updated_at; never mutated.
 */
class ApprovalAction extends Model
{
    public const UPDATED_AT = null;

    public const DECISION_SUBMIT = 'submit';

    public const DECISION_APPROVE = 'approve';

    public const DECISION_REJECT = 'reject';

    public const DECISION_RETURN = 'return';

    public const DECISION_ESCALATE = 'escalate';

    protected $fillable = [
        'approval_request_id', 'approval_stage_id', 'user_id', 'decision', 'comment',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'approval_request_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ApprovalStage::class, 'approval_stage_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
