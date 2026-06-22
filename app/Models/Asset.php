<?php

namespace App\Models;

use App\Domain\Entities\BelongsToEntity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use BelongsToEntity, HasFactory;

    public const METHOD_STRAIGHT_LINE = 'straight_line';

    public const METHOD_REDUCING_BALANCE = 'reducing_balance';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISPOSED = 'disposed';

    protected $fillable = [
        'entity_id', 'code', 'name', 'category',
        'asset_account_id', 'depreciation_expense_account_id', 'accumulated_depreciation_account_id',
        'cost_center_id', 'fund_id',
        'acquisition_date', 'cost', 'residual_value', 'accumulated_depreciation',
        'depreciation_method', 'useful_life_months', 'reducing_balance_rate',
        'status', 'disposed_on',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'disposed_on' => 'date',
            'cost' => 'decimal:2',
            'residual_value' => 'decimal:2',
            'accumulated_depreciation' => 'decimal:2',
            'reducing_balance_rate' => 'decimal:6',
            'useful_life_months' => 'integer',
        ];
    }

    public function depreciationEntries(): HasMany
    {
        return $this->hasMany(DepreciationEntry::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** Net book value = cost − accumulated depreciation. */
    public function netBookValue(): string
    {
        return bcsub((string) $this->cost, (string) $this->accumulated_depreciation, 2);
    }

    /** Total amount that may be depreciated (cost − residual). */
    public function depreciableBase(): string
    {
        return bcsub((string) $this->cost, (string) $this->residual_value, 2);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
