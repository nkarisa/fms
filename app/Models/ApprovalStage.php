<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApprovalStage extends Model
{
    use HasFactory;

    public const RULE_SINGLE = 'single';

    public const RULE_ALL = 'all';

    public const RULE_N_OF_M = 'n_of_m';

    protected $fillable = [
        'approval_workflow_id', 'position', 'name', 'rule', 'quorum', 'allow_self_approval',
        'escalation_hours', 'escalate_to_role',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'quorum' => 'integer',
            'allow_self_approval' => 'boolean',
            'escalation_hours' => 'integer',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'approval_workflow_id');
    }

    public function actors(): HasMany
    {
        return $this->hasMany(ApprovalStageActor::class);
    }

    public function nextStage(): ?self
    {
        return self::where('approval_workflow_id', $this->approval_workflow_id)
            ->where('position', '>', $this->position)
            ->orderBy('position')
            ->first();
    }
}
