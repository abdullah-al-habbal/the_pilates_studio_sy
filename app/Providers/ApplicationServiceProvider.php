<?php

declare(strict_types=1);

// filePath: app/Providers/AppServiceProvider.php

namespace App\Providers;

use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Package;
use App\Models\Testimonial;
use App\Models\User;
use App\Repositories\Eloquent\AppSetting\AppSettingEloquentRepository;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\BookingSession\BookingSessionEloquentRepository;
use App\Repositories\Eloquent\ClassCategory\ClassCategoryEloquentRepository;
use App\Repositories\Eloquent\Classes\ClassesEloquentRepository;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Repositories\Eloquent\Instructor\InstructorEloquentRepository;
use App\Repositories\Eloquent\Package\PackageEloquentRepository;
use App\Repositories\Eloquent\StaticPage\StaticPageEloquentRepository;
use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use App\Repositories\Eloquent\User\UserEloquentRepository;
use App\Services\AppSetting\AppSettingService;
use App\Services\AppSetting\SettingCatalog;
use App\Services\Booking\BookingService;
use App\Services\BookingSession\BookingSessionService;
use App\Services\ClassCategory\ClassCategoryService;
use App\Services\Classes\ClassesService;
use App\Services\ClassSession\ClassSessionService;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\PricingService;
use App\Services\Dashboard\StatsService;
use App\Services\Instructor\InstructorService;
use App\Services\Landing\LandingDataService;
use App\Services\Package\PackageService;
use App\Services\StaticPage\StaticPageService;
use App\Services\Testimonial\TestimonialService;
use App\Services\User\UserService;
use BezhanSalleh\LanguageSwitch\LanguageSwitch;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class ApplicationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClassesEloquentRepository::class, function ($app) {
            return new ClassesEloquentRepository($app->make(Classes::class));
        });
        $this->app->bind(ClassSessionEloquentRepository::class, function ($app) {
            return new ClassSessionEloquentRepository($app->make(ClassSession::class));
        });

        $this->app->bind(ClassCategoryEloquentRepository::class);
        $this->app->bind(InstructorEloquentRepository::class);
        $this->app->bind(UserEloquentRepository::class);
        $this->app->bind(BookingEloquentRepository::class);
        $this->app->bind(BookingSessionEloquentRepository::class);

        $this->app->bind(BookingService::class);
        $this->app->bind(BookingSessionService::class);
        $this->app->bind(ClassCategoryService::class);
        $this->app->bind(ClassSessionService::class);
        $this->app->bind(ClassesService::class);
        $this->app->bind(InstructorService::class);
        $this->app->bind(UserService::class);
        $this->app->bind(StatsService::class);

        $this->app->bind(PackageEloquentRepository::class, function ($app) {
            return new PackageEloquentRepository(
                $app->make(CurrencyService::class),
                $app->make(PricingService::class),
                $app->make(Package::class),
            );
        });
        $this->app->bind(PackageService::class);

        $this->app->bind(AppSettingEloquentRepository::class);
        $this->app->bind(AppSettingService::class);
        $this->app->singleton(SettingCatalog::class);

        $this->app->bind(StaticPageEloquentRepository::class);
        $this->app->bind(StaticPageService::class);

        $this->app->bind(TestimonialEloquentRepository::class, function ($app) {
            return new TestimonialEloquentRepository($app->make(Testimonial::class));
        });
        $this->app->bind(TestimonialService::class);

        $this->app->bind(LandingDataService::class);
    }

    /**
     * The single source of truth for who may do what with money. The rules are exactly the ones the
     * actions used to check inline; every finance action, view and Filament page asks these gates.
     */
    private function configureFinancialAbilities(): void
    {
        Gate::define('finance.refund', fn (?User $user): bool => $user?->isMainAdmin() === true);
        Gate::define('finance.approve-expenses', fn (?User $user): bool => $user?->isMainAdmin() === true);
        Gate::define('finance.view-reports', fn (?User $user): bool => $user?->isMainAdmin() === true);
        Gate::define('finance.override-rates', fn (?User $user): bool => $user?->isAdmin() === true);
        Gate::define('finance.view-rate-audits', fn (?User $user): bool => $user?->isAdmin() === true);
    }

    public function boot(): void
    {
        // Admin URLs carry numeric ids into int-typed action parameters: a malformed id is a 404, not a 500.
        foreach (['sessionId', 'bookingId', 'bookingSessionId', 'classId', 'imageId', 'userId', 'orderId', 'packageId', 'entryId', 'settingId'] as $idParameter) {
            Route::pattern($idParameter, '[0-9]{1,18}'); // longer numbers do not fit an int
        }

        LanguageSwitch::configureUsing(function (LanguageSwitch $switch) {
            $switch
                ->locales(['ar', 'en'])
                ->visible(outsidePanels: true);
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
        $this->configureFinancialAbilities();
        Gate::define('settings.manage', fn (?User $user): bool => $user?->isAdmin() === true && $user->isActive());
        Gate::define('testimonials.manage', fn (?User $user): bool => $user?->isAdmin() === true && $user->isActive());
        Gate::define('records.manage', fn (?User $user): bool => $user?->isAdmin() === true && $user->isActive());
        $this->configureModelProtections();
        $this->configureDatabase();
        $this->configurePasswordDefaults();
        $this->shareViewData();
    }

    protected function shareViewData(): void
    {
        View::composer('layouts.operations', function ($view) {
            $currencyService = app(CurrencyService::class);
            $view->with([
                'currencyService' => $currencyService,
                'defaultCurrency' => $currencyService->getDefaultCurrency(),
            ]);
        });
    }

    protected function configureModelProtections(): void
    {
        $isLocal = $this->app->environment('local', 'development');

        Model::automaticallyEagerLoadRelationships();
        Model::preventSilentlyDiscardingAttributes($isLocal);
        Model::preventAccessingMissingAttributes($isLocal);
        Model::shouldBeStrict($isLocal);
        Model::unguard(false);
    }

    protected function configureDatabase(): void
    {
        if ($this->app->environment('production')) {
            if (config('app.force_https', false)) {
                URL::forceScheme('https');
            }

            DB::statement('SET SESSION sql_mode = STRICT_ALL_TABLES');
            DB::statement('SET SESSION group_concat_max_len = 1000000');
        } else {
            DB::listen(function ($query) {
                if ($query->time > 500) {
                    Log::warning('Slow query detected', [
                        'sql' => $query->sql,
                        'bindings' => $query->bindings,
                        'time' => $query->time,
                        'connection' => $query->connectionName,
                    ]);
                }
            });
        }
    }

    protected function configurePasswordDefaults(): void
    {
        Password::defaults(function () {
            return Password::min(8)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised();
        });
    }
}
