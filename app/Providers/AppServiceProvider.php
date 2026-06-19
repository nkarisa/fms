<?php

namespace App\Providers;

use App\Domain\Approvals\ScopeResolverRegistry;
use App\Domain\Entities\EntityContext;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One entity-access context per request; populated from the actor's scope.
        $this->app->scoped(EntityContext::class);

        // Approval actor "scope" resolvers (pluggable). Default: the location
        // head(s) for the record's entity — role holders scoped to that entity.
        $this->app->singleton(ScopeResolverRegistry::class, function () {
            $registry = new ScopeResolverRegistry;

            $registry->register('location_head', fn (ApprovalRequest $request) => User::role('Location Head')
                ->pluck('id')
                ->all());

            return $registry;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
