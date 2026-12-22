<?php

namespace Raccount\Sso;

use Illuminate\Auth\Events\Logout;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Raccount\Sso\Client\RaccountClient;
use Raccount\Sso\Commands\CheckCommand;
use Raccount\Sso\Commands\PruneWebhookEventsCommand;
use Raccount\Sso\Commands\SyncDirectoryCommand;
use Raccount\Sso\Contracts\UserResolver;
use Raccount\Sso\Directory\ClientCredentialsManager;
use Raccount\Sso\Directory\DirectorySyncService;
use Raccount\Sso\Events\UserCreated;
use Raccount\Sso\Events\UserDeleted;
use Raccount\Sso\Events\UserReactivated;
use Raccount\Sso\Events\UserSuspended;
use Raccount\Sso\Events\UserUpdated;
use Raccount\Sso\Http\Controllers\CallbackController;
use Raccount\Sso\Http\Controllers\ErrorController;
use Raccount\Sso\Http\Controllers\LauncherAccessController;
use Raccount\Sso\Http\Controllers\LauncherController;
use Raccount\Sso\Http\Controllers\LogoutController;
use Raccount\Sso\Http\Controllers\RedirectController;
use Raccount\Sso\Http\Middleware\AttemptSilentSsoLogin;
use Raccount\Sso\Http\Middleware\EnsureRaccountAccountActive;
use Raccount\Sso\Http\Middleware\RedirectAuthRoutesToSso;
use Raccount\Sso\Listeners\RevokeRaccountTokensOnLogout;
use Raccount\Sso\Listeners\UpdateAccountStatus;
use Raccount\Sso\Resolvers\DefaultUserResolver;
use Raccount\Sso\Tokens\TokenService;
use Raccount\Sso\Webhooks\WebhookController;

final class RaccountSsoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/raccount-sso.php', 'raccount-sso');

        $this->app->singleton('raccount-sso.client', static fn ($app): RaccountClient => new RaccountClient(
            $app->make(Factory::class),
        ));

        $this->app->bind(
            UserResolver::class,
            (string) config('raccount-sso.user.resolver', DefaultUserResolver::class),
        );

        $this->app->singleton(TokenService::class);

        $this->app->singleton(ClientCredentialsManager::class);
        $this->app->singleton(DirectorySyncService::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/config/raccount-sso.php' => config_path('raccount-sso.php'),
        ], 'raccount-sso-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'raccount-sso-migrations');

        $this->loadViewsFrom(__DIR__.'/resources/views', 'raccount');

        $this->publishes([
            __DIR__.'/resources/views' => resource_path('views/vendor/raccount'),
        ], 'raccount-sso-views');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CheckCommand::class,
                SyncDirectoryCommand::class,
                PruneWebhookEventsCommand::class,
            ]);
        }

        $this->registerRoutes();

        if (class_exists(EncryptCookies::class)) {
            EncryptCookies::except(array_values(array_unique(array_filter([
                (string) config('raccount-sso.silent.checked_cookie', 'raccount_sso_checked'),
                (string) config('raccount-sso.silent.hint_cookie', 'raccount_sso_epoch'),
            ]))));
        }

        Event::listen(Logout::class, RevokeRaccountTokensOnLogout::class);

        if (config('raccount-sso.webhooks.enabled') === true && config('raccount-sso.webhooks.listeners_enabled') === true) {
            foreach ([UserCreated::class, UserUpdated::class, UserSuspended::class, UserReactivated::class, UserDeleted::class] as $webhookEvent) {
                Event::listen($webhookEvent, UpdateAccountStatus::class);
            }
        }

        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('raccount.active', EnsureRaccountAccountActive::class);
        $router->aliasMiddleware('raccount.exclusive', RedirectAuthRoutesToSso::class);
        $router->aliasMiddleware('raccount.silent', AttemptSilentSsoLogin::class);
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        if (config('raccount-sso.routes.enabled') === true) {
            $prefix = (string) config('raccount-sso.routes.prefix', 'raccount');
            $this->registerLoginRoutes($prefix, 'raccount.');

            if ($prefix === 'raccount') {
                $this->registerLoginRoutes('reducates-account', 'raccount.reducates-account.');
            }
        }

        if ((bool) config('raccount-sso.launcher.enabled', true)) {
            $prefix = (string) config('raccount-sso.routes.prefix', 'raccount');
            $this->registerLauncherRoutes($prefix, 'raccount.');

            if ($prefix === 'raccount') {
                $this->registerLauncherRoutes('reducates-account', 'raccount.reducates-account.');
            }
        }

        if (config('raccount-sso.webhooks.enabled') === true) {
            $path = (string) config('raccount-sso.webhooks.path', 'raccount/webhook');
            $middleware = (array) config('raccount-sso.webhooks.middleware', ['throttle:60,1']);

            Route::post($path, WebhookController::class)->middleware($middleware);

            if (trim($path, '/') === 'raccount/webhook') {
                Route::post('reducates-account/webhook', WebhookController::class)->middleware($middleware);
            }
        }
    }

    private function registerLauncherRoutes(string $prefix, string $namePrefix): void
    {
        Route::middleware((array) config('raccount-sso.launcher.middleware', ['web', 'throttle:60,1']))
            ->get($prefix.'/launcher', LauncherController::class)
            ->name($namePrefix.'launcher');

        Route::middleware((array) config('raccount-sso.launcher.access_middleware', ['throttle:600,1,launcher-access']))
            ->post($prefix.'/launcher/access', LauncherAccessController::class)
            ->name($namePrefix.'launcher.access');
    }

    private function registerLoginRoutes(string $prefix, string $namePrefix): void
    {
        Route::middleware((array) config('raccount-sso.routes.middleware', ['web']))
            ->prefix($prefix)
            ->name($namePrefix)
            ->group(static function (): void {
                Route::get('/redirect', [RedirectController::class, 'login'])->name('login');
                Route::get('/register', [RedirectController::class, 'register'])->name('register');
                Route::get('/silent', [RedirectController::class, 'silent'])->name('silent');
                Route::get('/callback', CallbackController::class)->name('callback');
                Route::get('/error', ErrorController::class)->name('error');

                if (config('raccount-sso.routes.logout_enabled') === true) {
                    Route::post('/logout', LogoutController::class)->name('logout');
                }
            });
    }
}
