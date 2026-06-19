<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApprovalWorkflow extends Model
{
    use HasFactory;

    protected $fillable = [
        'organisation_id', 'record_type', 'name', 'version', 'conditions', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'version' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ApprovalStage::class)->orderBy('position');
    }

    public function firstStage(): ?ApprovalStage
    {
        return $this->stages()->first();
    }
}
