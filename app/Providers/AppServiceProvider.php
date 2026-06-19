<?php

namespace App\Providers;

use App\Domain\Entities\EntityContext;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
