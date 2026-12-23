<?php

namespace ReducatesAccount\Sso;

use Illuminate\Auth\Events\Logout;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;
use ReducatesAccount\Sso\Commands\CheckCommand;
use ReducatesAccount\Sso\Commands\PruneWebhookEventsCommand;
use ReducatesAccount\Sso\Commands\SyncDirectoryCommand;
use ReducatesAccount\Sso\Contracts\UserResolver;
use ReducatesAccount\Sso\Directory\ClientCredentialsManager;
use ReducatesAccount\Sso\Directory\DirectorySyncService;
use ReducatesAccount\Sso\Events\UserCreated;
use ReducatesAccount\Sso\Events\UserDeleted;
use ReducatesAccount\Sso\Events\UserReactivated;
use ReducatesAccount\Sso\Events\UserSuspended;
use ReducatesAccount\Sso\Events\UserUpdated;
use ReducatesAccount\Sso\Http\Controllers\CallbackController;
use ReducatesAccount\Sso\Http\Controllers\ErrorController;
use ReducatesAccount\Sso\Http\Controllers\LauncherAccessController;
use ReducatesAccount\Sso\Http\Controllers\LauncherController;
use ReducatesAccount\Sso\Http\Controllers\LogoutController;
use ReducatesAccount\Sso\Http\Controllers\RedirectController;
use ReducatesAccount\Sso\Http\Middleware\AttemptSilentSsoLogin;
use ReducatesAccount\Sso\Http\Middleware\EnsureReducatesAccountActive;
use ReducatesAccount\Sso\Http\Middleware\RedirectAuthRoutesToSso;
use ReducatesAccount\Sso\Listeners\RevokeReducatesAccountTokensOnLogout;
use ReducatesAccount\Sso\Listeners\UpdateAccountStatus;
use ReducatesAccount\Sso\Resolvers\DefaultUserResolver;
use ReducatesAccount\Sso\Tokens\TokenService;
use ReducatesAccount\Sso\Webhooks\WebhookController;

final class ReducatesAccountSsoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/reducates-account-sso.php', 'reducates-account-sso');

        $this->app->singleton('reducates-account-sso.client', static fn ($app): ReducatesAccountClient => new ReducatesAccountClient(
            $app->make(Factory::class),
        ));

        $this->app->bind(
            UserResolver::class,
            (string) config('reducates-account-sso.user.resolver', DefaultUserResolver::class),
        );

        $this->app->singleton(TokenService::class);

        $this->app->singleton(ClientCredentialsManager::class);
        $this->app->singleton(DirectorySyncService::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/config/reducates-account-sso.php' => config_path('reducates-account-sso.php'),
        ], 'reducates-account-sso-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'reducates-account-sso-migrations');

        $this->loadViewsFrom(__DIR__.'/resources/views', 'reducates-account');

        $this->publishes([
            __DIR__.'/resources/views' => resource_path('views/vendor/reducates-account'),
        ], 'reducates-account-sso-views');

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
                (string) config('reducates-account-sso.silent.checked_cookie', 'reducates_account_sso_checked'),
                (string) config('reducates-account-sso.silent.hint_cookie', 'reducates_account_sso_epoch'),
            ]))));
        }

        Event::listen(Logout::class, RevokeReducatesAccountTokensOnLogout::class);

        if (config('reducates-account-sso.webhooks.enabled') === true && config('reducates-account-sso.webhooks.listeners_enabled') === true) {
            foreach ([UserCreated::class, UserUpdated::class, UserSuspended::class, UserReactivated::class, UserDeleted::class] as $webhookEvent) {
                Event::listen($webhookEvent, UpdateAccountStatus::class);
            }
        }

        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('reducates-account.active', EnsureReducatesAccountActive::class);
        $router->aliasMiddleware('reducates-account.exclusive', RedirectAuthRoutesToSso::class);
        $router->aliasMiddleware('reducates-account.silent', AttemptSilentSsoLogin::class);
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        if (config('reducates-account-sso.routes.enabled') === true) {
            $prefix = (string) config('reducates-account-sso.routes.prefix', 'reducates-account');
            $this->registerLoginRoutes($prefix, 'reducates-account.');
        }

        if ((bool) config('reducates-account-sso.launcher.enabled', true)) {
            $prefix = (string) config('reducates-account-sso.routes.prefix', 'reducates-account');
            $this->registerLauncherRoutes($prefix, 'reducates-account.');
        }

        if (config('reducates-account-sso.webhooks.enabled') === true) {
            $path = (string) config('reducates-account-sso.webhooks.path', 'reducates-account/webhook');
            $middleware = (array) config('reducates-account-sso.webhooks.middleware', ['throttle:60,1']);

            Route::post($path, WebhookController::class)->middleware($middleware);
        }
    }

    private function registerLauncherRoutes(string $prefix, string $namePrefix): void
    {
        Route::middleware((array) config('reducates-account-sso.launcher.middleware', ['web', 'throttle:60,1']))
            ->get($prefix.'/launcher', LauncherController::class)
            ->name($namePrefix.'launcher');

        Route::middleware((array) config('reducates-account-sso.launcher.access_middleware', ['throttle:600,1,launcher-access']))
            ->post($prefix.'/launcher/access', LauncherAccessController::class)
            ->name($namePrefix.'launcher.access');
    }

    private function registerLoginRoutes(string $prefix, string $namePrefix): void
    {
        Route::middleware((array) config('reducates-account-sso.routes.middleware', ['web']))
            ->prefix($prefix)
            ->name($namePrefix)
            ->group(static function (): void {
                Route::get('/redirect', [RedirectController::class, 'login'])->name('login');
                Route::get('/register', [RedirectController::class, 'register'])->name('register');
                Route::get('/silent', [RedirectController::class, 'silent'])->name('silent');
                Route::get('/callback', CallbackController::class)->name('callback');
                Route::get('/error', ErrorController::class)->name('error');

                if (config('reducates-account-sso.routes.logout_enabled') === true) {
                    Route::post('/logout', LogoutController::class)->name('logout');
                }
            });
    }
}
