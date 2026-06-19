<?php

namespace App\Domain\Approvals;

use App\Models\ApprovalRequest;

/**
 * Maps a named actor "scope" (e.g. "location_head") to the set of user ids
 * eligible for a given approval request. Resolvers are pluggable so new scopes
 * can be added without touching the engine.
 *
 * @phpstan-type Resolver callable(ApprovalRequest): int[]
 */
class ScopeResolverRegistry
{
    /** @var array<string, callable> */
    private array $resolvers = [];

    public function register(string $scope, callable $resolver): void
    {
        $this->resolvers[$scope] = $resolver;
    }

    public function has(string $scope): bool
    {
        return isset($this->resolvers[$scope]);
    }

    /**
     * @return int[]
     */
    public function resolve(string $scope, ApprovalRequest $request): array
    {
        if (! $this->has($scope)) {
            return [];
        }

        return array_values(array_unique(($this->resolvers[$scope])($request)));
    }
}
