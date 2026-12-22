<?php

use Raccount\Sso\Client\RaccountClient;
use Raccount\Sso\Exceptions\ConfigurationInvalid;

it('defaults the server base url to null and ships the v0.5 config defaults', function (): void {
    $config = require __DIR__.'/../../src/config/raccount-sso.php';

    expect($config['server']['base_url'])->toBeNull()
        ->and($config['server']['logout_path'])->toBe('/oauth/logout')
        ->and($config['server']['account_path'])->toBe('/account')
        ->and($config['server']['security_path'])->toBe('/account/security')
        ->and($config['server']['danger_path'])->toBe('/account/danger')
        ->and($config['server']['forgot_password_path'])->toBe('/forgot-password')
        ->and($config['provider_name'])->toBe('Reducates Account')
        ->and($config['redirects']['on_error'])->toBe('raccount.error')
        ->and($config['logout'])->toBe([
            'global' => true,
            'post_logout_redirect_uri' => null,
        ])
        ->and($config['silent'])->toBe([
            'enabled' => true,
            'cooldown_seconds' => 300,
            'checked_cookie' => 'raccount_sso_checked',
            'hint_cookie' => 'raccount_sso_epoch',
            'except' => [],
        ]);
});

it('still rejects an explicitly empty base url at the client level', function (): void {
    // The config default covers normal deployments; an operator who forces the
    // value to null still gets a loud ConfigurationInvalid instead of a
    // request to a garbage host.
    config()->set('raccount-sso.server.base_url', null);

    $this->expectException(ConfigurationInvalid::class);

    app(RaccountClient::class)->ping();
});
