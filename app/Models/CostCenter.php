<?php

namespace App\Models;

use App\Domain\Entities\BelongsToEntity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Entity-scoped cost center. Permanent (departments) or project (events with a
 * ring-fenced budget that can be closed).
 */
class CostCenter extends Model
{
    use BelongsToEntity, HasFactory;

    public const TYPE_PERMANENT = 'permanent';

    public const TYPE_PROJECT = 'project';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'entity_id', 'parent_id', 'code', 'name', 'type', 'owner_user_id',
        'start_date', 'end_date', 'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function isProject(): bool
    {
        return $this->type === self::TYPE_PROJECT;
    }

    public function budgetFor(int $fiscalYearId): ?Budget
    {
        return $this->budgets()->where('fiscal_year_id', $fiscalYearId)->first();
    }
}
