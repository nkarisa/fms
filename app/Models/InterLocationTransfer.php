<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterLocationTransfer extends Model
{
    use HasFactory;

    public const STATUS_PENDING_ACCEPTANCE = 'pending_acceptance';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'source_entity_id', 'destination_entity_id', 'source_currency_code',
        'destination_currency_code', 'source_amount', 'destination_amount',
        'description', 'status', 'source_journal_id', 'destination_journal_id',
        'initiated_by', 'accepted_by', 'accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'source_amount' => 'decimal:2',
            'destination_amount' => 'decimal:2',
            'accepted_at' => 'datetime',
        ];
    }

    public function sourceEntity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'source_entity_id');
    }

    public function destinationEntity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'destination_entity_id');
    }

    public function isPendingAcceptance(): bool
    {
        return $this->status === self::STATUS_PENDING_ACCEPTANCE;
    }
}
