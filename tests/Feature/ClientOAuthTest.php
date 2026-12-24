<?php

use Illuminate\Support\Facades\Http;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;
use ReducatesAccount\Sso\Exceptions\ConfigurationInvalid;
use ReducatesAccount\Sso\Exceptions\InvalidGrant;
use ReducatesAccount\Sso\Exceptions\TokenExchangeFailed;
use ReducatesAccount\Sso\Facades\ReducatesAccount;

it('builds the authorization url with pkce and scopes', function (): void {
    $url = app(ReducatesAccountClient::class)->authorizationUrl('state-123', 'challenge-abc');

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://account.test/oauth/authorize')
        ->and($query)->toMatchArray([
            'response_type' => 'code',
            'client_id' => '11111111-1111-1111-1111-111111111111',
            'redirect_uri' => 'https://app.test/reducates-account/callback',
            'scope' => 'profile email',
            'state' => 'state-123',
            'code_challenge' => 'challenge-abc',
            'code_challenge_method' => 'S256',
        ])
        ->and($query)->not->toHaveKey('prompt');
});

it('includes the prompt parameter when configured', function (): void {
    $url = app(ReducatesAccountClient::class)->authorizationUrl('s', 'c', 'consent');

    expect($url)->toContain('prompt=consent');
});

it('merges extra authorization params without overriding core params', function (): void {
    $url = app(ReducatesAccountClient::class)->authorizationUrl('state-1', 'challenge-1', 'none', [
        'response_mode' => 'query',
        'response_type' => 'token',
        'client_id' => 'spoofed',
        'empty' => '',
        'absent' => null,
    ]);

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($query['response_mode'])->toBe('query')
        ->and($query['prompt'])->toBe('none')
        ->and($query['response_type'])->toBe('code')
        ->and($query['client_id'])->toBe('11111111-1111-1111-1111-111111111111')
        ->and($query)->not->toHaveKey('empty')
        ->and($query)->not->toHaveKey('absent');
});

it('signs the logout url matching golden vector 1 with a post logout redirect uri', function (): void {
    config()->set('reducates-account-sso.client.id', 'client-123');
    config()->set('reducates-account-sso.client.secret', 'secret-abc');

    $url = ReducatesAccount::logoutUrl('https://app.other-domain.org/', 1700000000);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://account.test/oauth/logout?')
        ->and($query)->toBe([
            'client_id' => 'client-123',
            'post_logout_redirect_uri' => 'https://app.other-domain.org/',
            'ts' => '1700000000',
            'sig' => '502428f958b7dfa26187d2ecd6bde0b5a81765bb64e9471ab1c2aeb3ed838d3c',
        ]);
});

it('signs the logout url matching golden vector 2 without a post logout redirect uri', function (): void {
    config()->set('reducates-account-sso.client.id', 'client-123');
    config()->set('reducates-account-sso.client.secret', 'secret-abc');

    $emptyUrl = ReducatesAccount::logoutUrl('', 1700000000);
    parse_str((string) parse_url($emptyUrl, PHP_URL_QUERY), $emptyQuery);

    $nullUrl = ReducatesAccount::logoutUrl(null, 1700000000);
    parse_str((string) parse_url($nullUrl, PHP_URL_QUERY), $nullQuery);

    expect($emptyUrl)->toStartWith('https://account.test/oauth/logout?')
        ->and($emptyQuery)->toBe([
            'client_id' => 'client-123',
            'ts' => '1700000000',
            'sig' => '46dc35bc375ea4ef76888c5a8c39beacd1f1a7298a0018c6dd7313fec406dfb9',
        ])
        ->and($nullQuery)->toBe($emptyQuery)
        ->and($emptyQuery)->not->toHaveKey('post_logout_redirect_uri');
});

it('builds account, security, danger, and forgot password urls', function (): void {
    expect(ReducatesAccount::accountUrl())->toBe('https://account.test/account')
        ->and(ReducatesAccount::accountUrl('/custom/path'))->toBe('https://account.test/custom/path')
        ->and(ReducatesAccount::accountUrl('custom/path'))->toBe('https://account.test/custom/path')
        ->and(ReducatesAccount::securityUrl())->toBe('https://account.test/account/security')
        ->and(ReducatesAccount::dangerUrl())->toBe('https://account.test/account/danger')
        ->and(ReducatesAccount::forgotPasswordUrl())->toBe('https://account.test/forgot-password');
});

it('throws ConfigurationInvalid from accountUrl when base url is unset', function (): void {
    config()->set('reducates-account-sso.server.base_url', null);

    ReducatesAccount::accountUrl();
})->throws(ConfigurationInvalid::class);

it('exchanges an authorization code for a token pair', function (): void {
    Http::fake(['account.test/oauth/token' => Http::response([
        'token_type' => 'Bearer',
        'expires_in' => 900,
        'access_token' => 'at',
        'refresh_token' => 'rt',
        'scope' => 'profile email',
    ])]);

    $pair = app(ReducatesAccountClient::class)->exchangeCode('the-code', 'the-verifier');

    expect($pair->accessToken)->toBe('at')
        ->and($pair->refreshToken)->toBe('rt');

    Http::assertSent(function ($request): bool {
        $body = $request->data();

        return str_ends_with($request->url(), '/oauth/token')
            && $body['grant_type'] === 'authorization_code'
            && $body['code'] === 'the-code'
            && $body['code_verifier'] === 'the-verifier'
            && $body['redirect_uri'] === 'https://app.test/reducates-account/callback'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('11111111-1111-1111-1111-111111111111:'.str_repeat('a', 64)));
    });
});

it('refreshes a token and maps invalid_grant to the typed exception', function (): void {
    Http::fake(['account.test/oauth/token' => Http::response([
        'error' => 'invalid_grant',
        'error_description' => 'The refresh token has been revoked.',
    ], 400)]);

    app(ReducatesAccountClient::class)->refresh('stale-token');
})->throws(InvalidGrant::class);

it('maps other oauth errors to token exchange failures', function (): void {
    Http::fake(['account.test/oauth/token' => Http::response([
        'error' => 'invalid_client',
        'error_description' => 'Client authentication failed.',
    ], 401)]);

    app(ReducatesAccountClient::class)->clientCredentialsToken('sync:read');
})->throws(TokenExchangeFailed::class);

it('obtains a machine token via client credentials', function (): void {
    Http::fake(['account.test/oauth/token' => Http::response([
        'token_type' => 'Bearer',
        'expires_in' => 3600,
        'access_token' => 'm2m',
        'scope' => 'sync:read',
    ])]);

    $pair = app(ReducatesAccountClient::class)->clientCredentialsToken('sync:read');

    expect($pair->accessToken)->toBe('m2m');

    Http::assertSent(fn ($request): bool => $request->data()['grant_type'] === 'client_credentials'
        && $request->data()['scope'] === 'sync:read');
});

it('paginates the directory', function (): void {
    Http::fake(['account.test/api/v1/directory/users*' => Http::response([
        'data' => [[
            'sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'email_verified' => true,
            'status' => 'active',
            'updated_at' => '2026-09-07T00:00:00Z',
        ]],
        'next_cursor' => 'CUR1',
    ])]);

    $page = app(ReducatesAccountClient::class)->directoryPage('m2m-token', null, null, 200);

    expect($page->data)->toHaveCount(1)
        ->and($page->nextCursor)->toBe('CUR1');
});

it('resolves the client through the facade', function (): void {
    Http::fake(['account.test/api/v1/ping' => Http::response(['status' => 'ok'])]);

    expect(ReducatesAccount::ping())->toBeTrue();
});
