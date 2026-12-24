<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use ReducatesAccount\Sso\Exceptions\ConfigurationInvalid;
use ReducatesAccount\Sso\Models\LinkedAccount;
use ReducatesAccount\Sso\ReducatesAccountSsoServiceProvider;
use ReducatesAccount\Sso\Tests\Fixtures\User;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  TestResponse<Response>  $response
 */
function responseCookie(TestResponse $response, string $name): ?Cookie
{
    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->getName() === $name) {
            return $cookie;
        }
    }

    return null;
}

it('redirects to the authorization url with state and pkce in the session', function (): void {
    $response = $this->get('/reducates-account/redirect');

    $target = $response->headers->get('Location');
    parse_str((string) parse_url((string) $target, PHP_URL_QUERY), $query);

    expect($target)->toStartWith('https://account.test/oauth/authorize')
        ->and($query['state'])->toBe(session('reducates-account-sso.state'))
        ->and(strlen((string) $query['state']))->toBe(64)
        ->and($query['code_challenge'])->toBe(
            rtrim(strtr(base64_encode(hash('sha256', (string) session('reducates-account-sso.verifier'), true)), '+/', '-_'), '='),
        )
        ->and($query['code_challenge_method'])->toBe('S256');
});

it('sanitizes next return_to urls on redirect entry points', function (): void {
    $this->get('https://app.test/reducates-account/redirect?next='.urlencode('/docs?tab=api'));
    expect(session('reducates-account-sso.return_to'))->toBe('/docs?tab=api');

    $this->get('https://app.test/reducates-account/redirect?next='.urlencode('https://app.test/dashboard'));
    expect(session('reducates-account-sso.return_to'))->toBe('https://app.test/dashboard');

    foreach (['https://evil.test/steal', '//evil.test/steal', '/\\evil.test', 'javascript:alert(1)', "/ok\r\nSet-Cookie: bad=1"] as $bad) {
        $this->get('https://app.test/reducates-account/redirect?next='.urlencode($bad));
        expect(session('reducates-account-sso.return_to'))->toBeNull();
    }
});

it('redirects register route with prompt=create', function (): void {
    session(['reducates-account-sso.silent' => true]);

    $response = $this->get('/reducates-account/register?next='.urlencode('/onboarding'));

    $target = $response->headers->get('Location');
    parse_str((string) parse_url((string) $target, PHP_URL_QUERY), $query);

    expect($target)->toStartWith('https://account.test/oauth/authorize')
        ->and($query['prompt'])->toBe('create')
        ->and(session('reducates-account-sso.silent'))->toBeNull()
        ->and(session('reducates-account-sso.return_to'))->toBe('/onboarding');
});

it('redirects silent route with prompt=none and response_mode=query', function (): void {
    $response = $this->get('/reducates-account/silent?next='.urlencode('/articles/hello'));

    $target = $response->headers->get('Location');
    parse_str((string) parse_url((string) $target, PHP_URL_QUERY), $query);

    expect($target)->toStartWith('https://account.test/oauth/authorize')
        ->and($query['prompt'])->toBe('none')
        ->and($query['response_mode'])->toBe('query')
        ->and(session('reducates-account-sso.silent'))->toBeTrue()
        ->and(session('reducates-account-sso.return_to'))->toBe('/articles/hello');
});

it('handles silent login_required cleanly without error flash and sets checked cookie', function (): void {
    $response = $this->withSession([
        'reducates-account-sso.state' => str_repeat('a', 64),
        'reducates-account-sso.verifier' => str_repeat('v', 43),
        'reducates-account-sso.silent' => true,
        'reducates-account-sso.return_to' => '/articles/hello',
    ])->get('/reducates-account/callback?error=login_required');

    $response->assertRedirect('/articles/hello')
        ->assertSessionMissing('reducates-account-sso.error')
        ->assertSessionMissing('reducates-account-sso.state')
        ->assertSessionMissing('reducates-account-sso.verifier');

    $cookie = responseCookie($response, 'reducates_account_sso_checked');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getValue())->toBe('0')
        ->and($cookie->getDomain())->toBeNull()
        ->and($cookie->getPath())->toBe('/')
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe(Cookie::SAMESITE_LAX);
});

it('stores the epoch cookie value in reducates_account_sso_checked on silent login_required', function (): void {
    $response = $this->withSession([
        'reducates-account-sso.state' => str_repeat('a', 64),
        'reducates-account-sso.verifier' => str_repeat('v', 43),
        'reducates-account-sso.silent' => true,
    ])->withUnencryptedCookie('reducates_account_sso_epoch', 'deadbeef01234567')
        ->get('/reducates-account/callback?error=login_required');

    $response->assertRedirect('/')
        ->assertSessionMissing('reducates-account-sso.error');

    $cookie = responseCookie($response, 'reducates_account_sso_checked');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getValue())->toBe('deadbeef01234567');
});

it('completes the callback flow: login, session regeneration, encrypted tokens, clears checked cookie', function (): void {
    $this->get('/reducates-account/redirect?next='.urlencode('/welcome'));
    $state = session('reducates-account-sso.state');

    Http::fake([
        'account.test/oauth/token' => Http::response([
            'token_type' => 'Bearer',
            'expires_in' => 900,
            'access_token' => 'access-token-value',
            'refresh_token' => 'refresh-token-value',
            'scope' => 'profile email',
        ]),
        'account.test/api/v1/userinfo' => Http::response([
            'sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'email_verified' => true,
        ]),
    ]);

    $response = $this->get('/reducates-account/callback?code=auth-code&state='.$state);

    $response->assertRedirect('/welcome');

    $cookie = responseCookie($response, 'reducates_account_sso_checked');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeLessThan(time())
        ->and(Auth::check())->toBeTrue()
        ->and(Auth::user()->email)->toBe('budi@example.com');

    $account = LinkedAccount::query()->where('reducates_account_sub', '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0')->first();

    expect($account)->not->toBeNull()
        ->and($account->access_token)->toBe('access-token-value')
        ->and(DB::table('reducates_account_accounts')->where('id', $account->id)->value('access_token'))
        ->not->toBe('access-token-value');
});

it('aborts with 419 when the state does not match', function (): void {
    session([
        'reducates-account-sso.state' => str_repeat('a', 64),
        'reducates-account-sso.verifier' => str_repeat('v', 43),
    ]);

    $this->get('/reducates-account/callback?code=x&state=wrong')->assertStatus(419);
});

it('aborts with 419 when the state is missing from the session', function (): void {
    $this->get('/reducates-account/callback?code=x&state=whatever')->assertStatus(419);
});

it('redirects to reducates-account.error when the server reports an oauth error', function (): void {
    $this->get('/reducates-account/callback?error=access_denied&error_description=User+declined')
        ->assertRedirect(route('reducates-account.error'))
        ->assertSessionHas('reducates-account-sso.error', 'User declined');
});

it('redirects real errors to reducates-account.error even when the flow started silently', function (): void {
    $this->withSession([
        'reducates-account-sso.silent' => true,
        'reducates-account-sso.return_to' => '/articles/hello',
    ])->get('/reducates-account/callback?error=access_denied&error_description=Denied')
        ->assertRedirect(route('reducates-account.error'))
        ->assertSessionHas('reducates-account-sso.error', 'Denied');
});

it('redirects to reducates-account.error when the resolver rejects an unverified email', function (): void {
    $this->get('/reducates-account/redirect');
    $state = session('reducates-account-sso.state');

    Http::fake([
        'account.test/oauth/token' => Http::response([
            'token_type' => 'Bearer',
            'expires_in' => 900,
            'access_token' => 'access-token-value',
            'refresh_token' => 'refresh-token-value',
            'scope' => 'profile email',
        ]),
        'account.test/api/v1/userinfo' => Http::response([
            'sub' => '9a8b7c6d-5e4f-4321-0987-654321abcdef',
            'name' => 'Budi Santoso',
            'email' => 'unverified@example.com',
            'email_verified' => false,
        ]),
    ]);

    $this->get('/reducates-account/callback?code=auth-code&state='.$state)
        ->assertRedirect(route('reducates-account.error'))
        ->assertSessionHas('reducates-account-sso.error');

    expect(Auth::check())->toBeFalse();
});

it('redirects to reducates-account.error when the linked account is suspended', function (): void {
    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->id,
        'status' => LinkedAccount::STATUS_SUSPENDED,
    ]);

    $this->get('/reducates-account/redirect');
    $state = session('reducates-account-sso.state');

    Http::fake([
        'account.test/oauth/token' => Http::response([
            'token_type' => 'Bearer',
            'expires_in' => 900,
            'access_token' => 'access-token-value',
            'refresh_token' => 'refresh-token-value',
            'scope' => 'profile email',
        ]),
        'account.test/api/v1/userinfo' => Http::response([
            'sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'email_verified' => true,
        ]),
    ]);

    $this->get('/reducates-account/callback?code=auth-code&state='.$state)
        ->assertRedirect(route('reducates-account.error'))
        ->assertSessionHas('reducates-account-sso.error');

    expect(Auth::check())->toBeFalse();
});

it('renders the error page with provider name, message, retry link, and account link', function (): void {
    config()->set('reducates-account-sso.provider_name', 'Acme Identity');

    $this->withSession(['reducates-account-sso.error' => 'Consent was cancelled.'])
        ->get('/reducates-account/error')
        ->assertOk()
        ->assertSee('Acme Identity')
        ->assertSee('Consent was cancelled.')
        ->assertSee(route('reducates-account.login'))
        ->assertSee('https://account.test/account');
});

it('renders the error page even when base url is unconfigured', function (): void {
    config()->set('reducates-account-sso.server.base_url', null);

    $this->get('/reducates-account/error')
        ->assertOk()
        ->assertSee('Unable to sign in')
        ->assertSee(route('reducates-account.login'));
});

it('rejects GET requests to logout', function (): void {
    $this->get('/reducates-account/logout')->assertStatus(405);
});

it('logs out via POST, revokes, clears session, sets checked cookie, and redirects to signed global logout', function (): void {
    config()->set('reducates-account-sso.logout.global', true);
    config()->set('reducates-account-sso.logout.post_logout_redirect_uri', 'https://app.test/');

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->id,
        'status' => LinkedAccount::STATUS_ACTIVE,
        'access_token' => 'at',
        'refresh_token' => 'rt',
    ]);

    Http::fake(['account.test/oauth/revoke' => Http::response()]);

    $response = $this->actingAs($user)->post('/reducates-account/logout');
    $location = $response->headers->get('Location');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://account.test/oauth/logout?')
        ->and($query['client_id'])->toBe('11111111-1111-1111-1111-111111111111')
        ->and($query['post_logout_redirect_uri'])->toBe('https://app.test/')
        ->and($query)->toHaveKeys(['ts', 'sig'])
        ->and(Auth::check())->toBeFalse();

    $cookie = responseCookie($response, 'reducates_account_sso_checked');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getValue())->toBe('0')
        ->and($cookie->getDomain())->toBeNull()
        ->and($cookie->getPath())->toBe('/')
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe(Cookie::SAMESITE_LAX);

    $account = LinkedAccount::query()->where('reducates_account_sub', '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0')->first();

    expect($account->refresh_token)->toBeNull();

    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/oauth/revoke'));
    Http::assertSentCount(2);
});

it('revokes stored oauth tokens once when Auth::logout fires directly', function (): void {
    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '1f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->id,
        'status' => LinkedAccount::STATUS_ACTIVE,
        'access_token' => 'at-filament',
        'refresh_token' => 'rt-filament',
    ]);

    Http::fake(['account.test/oauth/revoke' => Http::response()]);

    $this->actingAs($user);
    Auth::logout();

    $account = LinkedAccount::query()->where('reducates_account_sub', '1f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0')->first();

    expect($account->access_token)->toBeNull()
        ->and($account->refresh_token)->toBeNull();

    Http::assertSentCount(2);
});

it('redirects to after_logout with checked cookie when global logout is disabled', function (): void {
    config()->set('reducates-account-sso.logout.global', false);
    config()->set('reducates-account-sso.redirects.after_logout', '/bye');

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);

    $response = $this->actingAs($user)->post('/reducates-account/logout');
    $response->assertRedirect('/bye');

    $cookie = responseCookie($response, 'reducates_account_sso_checked');

    expect($cookie)->not->toBeNull()
        ->and($cookie->getValue())->toBe('0')
        ->and(Auth::check())->toBeFalse();
});

it('fails fast on global logout when base url is unconfigured', function (): void {
    config()->set('reducates-account-sso.logout.global', true);
    config()->set('reducates-account-sso.server.base_url', null);

    $this->withoutExceptionHandling();

    $this->expectException(ConfigurationInvalid::class);

    $this->post('/reducates-account/logout');
});

it('does not register routes when the application routes are cached', function (): void {
    app()->instance('routes.cached', true);

    $before = Route::getRoutes()->getRoutes();

    (new ReducatesAccountSsoServiceProvider(app()))->boot();

    expect(Route::getRoutes()->getRoutes())->toBe($before);
});
