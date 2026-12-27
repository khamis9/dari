<?php

namespace App\Providers;

use App\Http\Middleware\EnsureUserHasRole;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\PettyCashEntry;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Support\Options;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Read once per request (and per queued job).
        $this->app->scoped(Options::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureSecurity();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Outside production, loading a relation inside a loop throws, so an N+1 query fails the tests.
        Model::preventLazyLoading(! app()->isProduction());

        // What an attachment belongs to, stored by name rather than by class.
        Relation::morphMap([
            'service' => Service::class,
            'service_item' => ServiceItem::class,
            'petty_cash_entry' => PettyCashEntry::class,
            'contract' => Contract::class,
            'lease' => Lease::class,
        ]);

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function configureSecurity(): void
    {
        // Production is served over HTTPS only: every generated URL (links, redirects, assets) uses it.
        if (app()->isProduction()) {
            URL::forceHttps();
        }

        // Livewire actions arrive at its own update endpoint, not the page's route. Re-run the role check
        // of the page the component came from on every action, so a client can never trigger an admin
        // component's methods (policies inside each action check again).
        Livewire::addPersistentMiddleware([EnsureUserHasRole::class]);
    }
}
