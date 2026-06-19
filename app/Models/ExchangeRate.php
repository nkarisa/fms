<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An effective-dated rate to convert the base currency (USD) into a quote
 * currency. Never mutated once published; supersede with a new effective row.
 */
class ExchangeRate extends Model
{
    public const TYPE_TRANSACTION = 'transaction';

    public const TYPE_AVERAGE = 'average';

    public const TYPE_CLOSING = 'closing';

    protected $fillable = [
        'base_currency_code', 'quote_currency_code', 'rate_type', 'rate',
        'effective_date', 'source', 'fetched_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:8',
            'effective_date' => 'date',
            'fetched_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
