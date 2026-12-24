<?php

use Illuminate\Support\Facades\Http;
use ReducatesAccount\Sso\Models\ReducatesAccountWebhookEvent;

it('passes reducates-account:check when everything is configured and reachable', function (): void {
    // The base TestCase enables webhooks globally, so a secret must be present
    // for the webhook-secrets check (it reads config at run time).
    config()->set('reducates-account-sso.webhooks.secrets', ['whsec_test']);

    Http::fake(['account.test/api/v1/ping' => Http::response(['status' => 'ok'])]);

    $this->artisan('reducates-account:check')->assertSuccessful();
});

it('fails reducates-account:check when the server is unreachable', function (): void {
    Http::fake(['account.test/api/v1/ping' => Http::response(['status' => 'error'], 500)]);

    $this->artisan('reducates-account:check')->assertFailed();
});

it('fails reducates-account:check when the client secret is missing', function (): void {
    config()->set('reducates-account-sso.client.secret', null);

    $this->artisan('reducates-account:check')->assertFailed();
});

it('fails reducates-account:check when webhooks are enabled without secrets', function (): void {
    config()->set('reducates-account-sso.webhooks.enabled', true);
    config()->set('reducates-account-sso.webhooks.secrets', []);

    $this->artisan('reducates-account:check')->assertFailed();
});

it('syncs the directory', function (): void {
    config()->set('reducates-account-sso.directory.enabled', true);

    Http::fake([
        'account.test/oauth/token' => Http::response(['expires_in' => 3600, 'access_token' => 'm2m']),
        'account.test/api/v1/directory/users*' => Http::response([
            'data' => [[
                'sub' => 'sub-1',
                'name' => 'Budi',
                'email' => 'budi@example.com',
                'email_verified' => true,
                'status' => 'active',
                'updated_at' => '2026-09-07T00:00:00Z',
            ]],
            'next_cursor' => null,
        ]),
    ]);

    $this->artisan('reducates-account:directory:sync')->assertSuccessful();
});

it('fails cleanly when --since is not a valid timestamp', function (): void {
    $this->artisan('reducates-account:directory:sync', ['--since' => 'not-a-timestamp'])
        ->expectsOutputToContain('Invalid --since value')
        ->assertFailed();
});

it('prunes old webhook events', function (): void {
    ReducatesAccountWebhookEvent::query()->create([
        'event_id' => '01JABCDEFGHJKMNPQRSTVWXYZ',
        'event_type' => 'user.updated',
        'payload' => [],
        'received_at' => now()->subDays(45),
    ]);

    $this->artisan('reducates-account:prune-webhooks', ['--days' => 30])->assertSuccessful();

    expect(ReducatesAccountWebhookEvent::query()->count())->toBe(0);
});
