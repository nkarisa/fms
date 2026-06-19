<?php

namespace App\Domain\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope applied to every entity-owned model. Filters queries to the
 * entities the current actor may access. A null allow-list (HQ-wide or
 * EntityContext::runUnscoped) leaves queries unfiltered.
 */
class EntityScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(EntityContext::class);
        $allowed = $context->allowedEntityIds();

        if ($allowed === null) {
            return; // no restriction
        }

        $builder->whereIn($model->getTable().'.entity_id', $allowed);
    }
}
