<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalStageActor extends Model
{
    use HasFactory;

    public const TYPE_USER = 'user';

    public const TYPE_ROLE = 'role';

    public const TYPE_SCOPE = 'scope';

    protected $fillable = ['approval_stage_id', 'actor_type', 'actor_value'];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ApprovalStage::class, 'approval_stage_id');
    }
}
