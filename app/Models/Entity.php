<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reporting entity (church location) in the organisation tree. The root is
 * the HQ. `entity_id` on transactional records points here; consolidation rolls
 * up a sub-tree (self + descendants) and translates to USD.
 */
class Entity extends Model
{
    use HasFactory;

    public const TYPE_HQ = 'hq';

    public const TYPE_REGION = 'region';

    public const TYPE_LOCATION = 'location';

    protected $fillable = [
        'organisation_id', 'parent_id', 'type', 'name', 'code',
        'country_id', 'transacting_currency_code', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function transactingCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'transacting_currency_code', 'code');
    }

    /**
     * IDs of this entity and all its descendants — the consolidation scope.
     */
    public function subtreeIds(): array
    {
        $ids = [$this->id];

        /** @var Collection<int, Entity> $children */
        $children = $this->children()->get();
        foreach ($children as $child) {
            $ids = array_merge($ids, $child->subtreeIds());
        }

        return $ids;
    }
}
