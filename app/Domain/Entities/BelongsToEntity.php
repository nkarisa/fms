<?php

namespace App\Domain\Entities;

use App\Models\Entity;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mix into any transactional model that is owned by a church-location entity.
 * Adds the entity() relation, applies the EntityScope global scope, and
 * auto-fills entity_id from the active EntityContext on create when unset.
 */
trait BelongsToEntity
{
    public static function bootBelongsToEntity(): void
    {
        static::addGlobalScope(new EntityScope);

        static::creating(function ($model) {
            if ($model->entity_id === null) {
                $model->entity_id = app(EntityContext::class)->activeEntityId();
            }
        });
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
