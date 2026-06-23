<?php

namespace App\Providers;

use App\Domain\Approvals\ScopeResolverRegistry;
use App\Domain\Entities\EntityContext;
use App\Models\ApprovalRequest;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\InterLocationTransfer;
use App\Models\Journal;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One entity-access context per request; populated from the actor's scope.
        $this->app->scoped(EntityContext::class);

        // Use Symfony ExpressionLanguage with its default in-memory cache. Without
        // this, the container injects the app's (database) PSR-6 cache, which
        // serialises parsed expressions and reads them back as incomplete classes.
        $this->app->bind(ExpressionLanguage::class,
            fn () => new ExpressionLanguage);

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
        // API rate limiting (NFR-API): per-user when authenticated, else per-IP.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));

        // Stable polymorphic type keys in the API and DB (not FQCNs). Non-strict
        // so third-party morphs (e.g. spatie's model_has_roles) keep working.
        Relation::morphMap([
            'journal' => Journal::class,
            'asset' => Asset::class,
            'employee' => Employee::class,
            'payslip' => Payslip::class,
            'inter_location_transfer' => InterLocationTransfer::class,
        ]);
    }
}
