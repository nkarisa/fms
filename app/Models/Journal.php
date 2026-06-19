<?php

namespace App\Models;

use App\Domain\Entities\BelongsToEntity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * Double-entry journal. Entity-scoped; immutable once posted (FR-ACC-6).
 */
class Journal extends Model
{
    use BelongsToEntity, HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'entity_id', 'accounting_period_id', 'reference', 'type', 'description',
        'journal_date', 'currency_code', 'status', 'posted_at', 'posted_by',
        'reverses_journal_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'journal_date' => 'date',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Posted journals are immutable — only allow the status transition that
        // marks a reversal, nothing else.
        static::updating(function (Journal $journal) {
            if ($journal->getOriginal('status') === self::STATUS_POSTED) {
                $dirty = array_keys($journal->getDirty());
                $allowed = ['status']; // posted -> reversed bookkeeping only
                if (array_diff($dirty, $allowed) !== []) {
                    throw new RuntimeException('A posted journal is immutable; use a reversing entry.');
                }
            }
        });

        static::deleting(function (Journal $journal) {
            if ($journal->status !== self::STATUS_DRAFT) {
                throw new RuntimeException('Only draft journals may be deleted.');
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function totalDebit(): string
    {
        return (string) $this->lines->sum('debit');
    }

    public function totalCredit(): string
    {
        return (string) $this->lines->sum('credit');
    }
}
