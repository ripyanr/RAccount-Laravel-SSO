<?php

namespace ReducatesAccount\Sso\Tests;

use Illuminate\Foundation\Application;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use ReducatesAccount\Sso\ReducatesAccountSsoServiceProvider;
use ReducatesAccount\Sso\Tests\Fixtures\User;

abstract class TestCase extends OrchestraTestCase
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [ReducatesAccountSsoServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('app.key', 'base64:2fl+Ktvkfl+Fuz4QpX7529bJcLh5VbJBroQ95cJ0eH4=');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);

        $app['config']->set('reducates-account-sso.server.base_url', 'https://account.test');
        $app['config']->set('reducates-account-sso.client.id', '11111111-1111-1111-1111-111111111111');
        $app['config']->set('reducates-account-sso.client.secret', str_repeat('a', 64));
        $app['config']->set('reducates-account-sso.client.redirect_uri', 'https://app.test/reducates-account/callback');
        $app['config']->set('reducates-account-sso.user.model', User::class);

        // The webhook route and its built-in listeners are registered when the
        // package provider boots, which happens before the test body runs, so
        // webhooks must be enabled here rather than from a helper.
        $app['config']->set('reducates-account-sso.webhooks.enabled', true);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
