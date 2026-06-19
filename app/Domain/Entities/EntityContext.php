<?php

namespace App\Domain\Entities;

/**
 * Holds the set of church-location entities the current actor may access, plus
 * the "active" entity that new records are written against. Bound as a request
 * singleton and populated from the authenticated user's scope.
 *
 * Cross-entity reads (HQ/group roles, consolidation) call runUnscoped().
 */
class EntityContext
{
    /** @var int[]|null null = no restriction (unscoped / HQ-wide) */
    private ?array $allowedEntityIds = null;

    private ?int $activeEntityId = null;

    private bool $unscoped = false;

    /**
     * @param  int[]  $entityIds
     */
    public function allow(array $entityIds): void
    {
        $this->allowedEntityIds = array_values(array_unique($entityIds));
    }

    public function allowAll(): void
    {
        $this->allowedEntityIds = null;
    }

    public function setActive(?int $entityId): void
    {
        $this->activeEntityId = $entityId;
    }

    public function activeEntityId(): ?int
    {
        return $this->activeEntityId;
    }

    /**
     * @return int[]|null null means "no filter" (scope is a no-op)
     */
    public function allowedEntityIds(): ?array
    {
        if ($this->unscoped || $this->allowedEntityIds === null) {
            return null;
        }

        return $this->allowedEntityIds;
    }

    public function isUnscoped(): bool
    {
        return $this->unscoped;
    }

    /**
     * Run a callback with entity scoping disabled (consolidation / HQ reads).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runUnscoped(callable $callback)
    {
        $previous = $this->unscoped;
        $this->unscoped = true;

        try {
            return $callback();
        } finally {
            $this->unscoped = $previous;
        }
    }
}
