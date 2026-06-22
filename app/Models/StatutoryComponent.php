<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatutoryComponent extends Model
{
    use HasFactory;

    public const STRATEGY_FLAT = 'flat';

    public const STRATEGY_PERCENTAGE = 'percentage';

    public const STRATEGY_PROGRESSIVE = 'progressive';

    public const STRATEGY_TIERED_CAP = 'tiered_cap';

    public const STRATEGY_FORMULA = 'formula';

    public const PAYER_EMPLOYEE = 'employee';

    public const PAYER_EMPLOYER = 'employer';

    public const PAYER_BOTH = 'both';

    protected $fillable = [
        'statutory_profile_id', 'code', 'name', 'strategy', 'base_expression',
        'payer', 'pipeline_order', 'params', 'liability_account_id', 'expense_account_id',
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'pipeline_order' => 'integer',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(StatutoryProfile::class, 'statutory_profile_id');
    }

    public function brackets(): HasMany
    {
        return $this->hasMany(StatutoryBracket::class)->orderBy('sort');
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    public function affectsEmployee(): bool
    {
        return in_array($this->payer, [self::PAYER_EMPLOYEE, self::PAYER_BOTH], true);
    }

    public function affectsEmployer(): bool
    {
        return in_array($this->payer, [self::PAYER_EMPLOYER, self::PAYER_BOTH], true);
    }
}
