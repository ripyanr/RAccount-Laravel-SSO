<?php

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;
use ReducatesAccount\Sso\Exceptions\ConfigurationInvalid;
use ReducatesAccount\Sso\Exceptions\RequestFailed;
use ReducatesAccount\Sso\Models\LinkedAccount;
use ReducatesAccount\Sso\ReducatesAccountSsoServiceProvider;
use ReducatesAccount\Sso\Tests\Fixtures\RecordingLauncherAccess;
use ReducatesAccount\Sso\Tests\Fixtures\User;
use Symfony\Component\HttpFoundation\Response;

const LAUNCHER_SUB = '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0';

const LAUNCHER_CLIENT_ID = '11111111-1111-1111-1111-111111111111';

function launcherAccess(?string $path = '/workspace'): RecordingLauncherAccess
{
    $access = new RecordingLauncherAccess($path);

    app()->instance(RecordingLauncherAccess::class, $access);
    config()->set('reducates-account-sso.launcher.access', RecordingLauncherAccess::class);

    return $access;
}

function launcherUser(?string $status = LinkedAccount::STATUS_ACTIVE, string $sub = LAUNCHER_SUB): User
{
    $user = User::query()->create(['name' => 'Budi', 'email' => 'budi@example.com']);

    if ($status !== null) {
        LinkedAccount::query()->create([
            'reducates_account_sub' => $sub,
            'user_type' => LinkedAccount::morphTypeFor($user),
            'user_id' => $user->getAuthIdentifier(),
            'status' => $status,
        ]);
    }

    return $user;
}

/**
 * A probe body signed the way Reducates Account signs it (contract B).
 *
 * @return array{sub: string, ts: int, sig: string}
 */
function probeBody(
    string $sub = LAUNCHER_SUB,
    ?int $ts = null,
    string $clientId = LAUNCHER_CLIENT_ID,
    ?string $secret = null,
): array {
    $ts ??= now()->getTimestamp();
    $secret ??= str_repeat('a', 64);

    return [
        'sub' => $sub,
        'ts' => $ts,
        'sig' => hash_hmac('sha256', "launcher-access\n{$clientId}\n{$sub}\n{$ts}", $secret),
    ];
}

/**
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function probe(array $body, string $uri = '/reducates-account/launcher/access'): TestResponse
{
    return test()->postJson($uri, $body);
}

// ---------------------------------------------------------------------------
// Access probe (contract B)
// ---------------------------------------------------------------------------

it('answers a signed probe with the path for the linked local user', function (): void {
    $access = launcherAccess();
    $user = launcherUser();

    probe(probeBody())
        ->assertOk()
        ->assertExactJson(['access' => true, 'path' => '/workspace'])
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($access->calls)->toHaveCount(1)
        ->and($access->calls[0]['sub'])->toBe(LAUNCHER_SUB)
        ->and($access->calls[0]['user']?->getAuthIdentifier())->toBe($user->getAuthIdentifier());
});

it('passes null to the resolver when no local user is linked', function (): void {
    $access = launcherAccess();

    probe(probeBody())->assertOk()->assertExactJson(['access' => true, 'path' => '/workspace']);

    expect($access->calls)->toBe([['user' => null, 'sub' => LAUNCHER_SUB]]);
});

it('denies a linked identity that is not active before asking the resolver', function (string $status): void {
    $access = launcherAccess();
    launcherUser($status);

    probe(probeBody())->assertOk()->assertExactJson(['access' => false, 'path' => null]);

    expect($access->calls)->toBe([]);
})->with([LinkedAccount::STATUS_SUSPENDED, LinkedAccount::STATUS_DELETED, 'unknown']);

it('denies a linked identity whose local user no longer exists', function (): void {
    $access = launcherAccess();
    launcherUser()->delete();

    probe(probeBody())->assertOk()->assertExactJson(['access' => false, 'path' => null]);

    expect($access->calls)->toBe([]);
});

it('denies when the resolver returns null', function (): void {
    launcherAccess(null);

    probe(probeBody())->assertOk()->assertExactJson(['access' => false, 'path' => null]);
});

it('denies when no access class is configured', function (): void {
    probe(probeBody())->assertOk()->assertExactJson(['access' => false, 'path' => null]);
});

it('fails loudly when the access class does not implement the contract', function (): void {
    config()->set('reducates-account-sso.launcher.access', User::class);

    probe(probeBody())->assertServerError();
});

it('resolves the access class on every request', function (): void {
    launcherAccess('/first');
    probe(probeBody())->assertJson(['path' => '/first']);

    launcherAccess('/second');
    probe(probeBody())->assertJson(['path' => '/second']);

    config()->set('reducates-account-sso.launcher.access', null);
    probe(probeBody())->assertJson(['access' => false]);
});

it('accepts safe paths', function (string $path): void {
    launcherAccess($path);

    probe(probeBody())->assertExactJson(['access' => true, 'path' => $path]);
})->with(['/', '/admin', '/portal/events?tab=all#top']);

it('treats an unsafe path as no access', function (string $path): void {
    launcherAccess($path);

    probe(probeBody())->assertOk()->assertExactJson(['access' => false, 'path' => null]);
})->with([
    'empty' => '',
    'relative' => 'workspace',
    'absolute url' => 'https://evil.test',
    'protocol relative' => '//evil.test',
    'backslash host' => '/\\evil.test',
    'backslash inside' => '/a\\b',
    'trailing newline' => "/admin\n",
    'tab' => "/\t/evil.test",
    'null byte' => "/a\0",
    'delete' => "/a\x7f",
    'c1 control' => "/a\u{0085}",
    'invalid utf-8' => "/a\xff",
]);

it('rejects probes that are not signed with this client', function (Closure $body): void {
    $access = launcherAccess();

    probe($body())
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'invalid_signature'])
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($access->calls)->toBe([]);
})->with([
    'empty body' => [fn (): array => []],
    'wrong secret' => [fn (): array => probeBody(secret: str_repeat('b', 64))],
    'wrong client' => [fn (): array => probeBody(clientId: 'someone-else')],
    'stale' => [fn (): array => probeBody(ts: now()->getTimestamp() - 301)],
    'future' => [fn (): array => probeBody(ts: now()->getTimestamp() + 302)],
    'swapped sub' => [fn (): array => ['sub' => 'another-sub'] + probeBody()],
    'missing sig' => [fn (): array => array_diff_key(probeBody(), ['sig' => true])],
    'missing ts' => [fn (): array => array_diff_key(probeBody(), ['ts' => true])],
    'empty sub' => [fn (): array => probeBody(sub: '')],
    'array sub' => [fn (): array => ['sub' => ['a']] + probeBody()],
    'non-numeric ts' => [fn (): array => ['ts' => 'now'] + probeBody()],
    'array sig' => [fn (): array => ['sig' => ['a']] + probeBody()],
]);

it('accepts a timestamp at the edge of the tolerance and as a digit string', function (): void {
    $this->freezeSecond();
    launcherAccess();

    probe(probeBody(ts: now()->getTimestamp() - 300))->assertOk();
    probe(probeBody(ts: now()->getTimestamp() + 300))->assertOk();

    $body = probeBody();
    probe(['ts' => (string) $body['ts']] + $body)->assertOk();
});

it('rejects probes while client credentials are missing', function (string $key): void {
    launcherAccess();
    config()->set("reducates-account-sso.client.{$key}", null);

    // Signed with the empty value an unconfigured application would otherwise use.
    $body = $key === 'secret' ? probeBody(secret: '') : probeBody(clientId: '');

    probe($body)->assertUnauthorized();
})->with(['id', 'secret']);

it('reads client credentials at request time', function (): void {
    launcherAccess();
    config()->set('reducates-account-sso.client.id', 'hydrated-client');
    config()->set('reducates-account-sso.client.secret', 'hydrated-secret');

    probe(probeBody(clientId: 'hydrated-client', secret: 'hydrated-secret'))->assertOk();
});

it('runs the probe without a session or csrf protection', function (): void {
    $route = Route::getRoutes()->getByName('reducates-account.launcher.access');

    expect($route?->gatherMiddleware())->toBe(['throttle:600,1,launcher-access']);

    probe(probeBody())->assertOk()->assertCookieMissing((string) config('session.cookie'));
});

it('keeps probes out of the webhook rate limit', function (): void {
    foreach (range(1, 61) as $ignored) {
        probe(probeBody())->assertOk();
    }

    // 61 probes exceed the webhook's 60 per minute, so a shared counter would answer 429.
    $this->postJson('/reducates-account/webhook', [])->assertOk();
});

// ---------------------------------------------------------------------------
// Browser route (contract C)
// ---------------------------------------------------------------------------

it('refuses guests', function (): void {
    Http::fake();

    $this->get('/reducates-account/launcher')->assertUnauthorized();

    Http::assertNothingSent();
});

it('returns an empty list without calling the server when there is no usable identity', function (?string $status): void {
    Http::fake();

    $this->actingAs(launcherUser($status))
        ->get('/reducates-account/launcher')
        ->assertOk()
        ->assertExactJson(['apps' => []]);

    Http::assertNothingSent();
})->with([null, LinkedAccount::STATUS_SUSPENDED, LinkedAccount::STATUS_DELETED]);

it('returns the apps Reducates Account lists for the linked identity', function (): void {
    $apps = [
        ['key' => 'account', 'name' => 'Account', 'url' => 'https://account.test/account', 'icon' => 'https://account.test/launcher/icons/account.svg'],
        ['key' => 'mail', 'name' => 'Mail', 'url' => 'https://mail.test/admin', 'icon' => 'https://account.test/launcher/icons/mail.svg'],
    ];
    Http::fake(['account.test/oauth/launcher' => Http::response(['apps' => $apps])]);

    $this->actingAs(launcherUser())
        ->get('/reducates-account/launcher')
        ->assertOk()
        ->assertExactJson(['apps' => $apps])
        ->assertHeader('Cache-Control', 'no-store, private');

    Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://account.test/oauth/launcher'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode(LAUNCHER_CLIENT_ID.':'.str_repeat('a', 64)))
        && $request->isForm()
        && $request->data() === ['sub' => LAUNCHER_SUB]);
});

it('answers 502 after a single attempt when Reducates Account cannot answer', function (Closure $fake): void {
    Http::fake(['account.test/oauth/launcher' => $fake()]);

    $this->actingAs(launcherUser())
        ->get('/reducates-account/launcher')
        ->assertStatus(502)
        ->assertExactJson(['apps' => []]);

    Http::assertSentCount(1);
})->with([
    'server error' => [fn () => Http::response([], 500)],
    'bad credentials' => [fn () => Http::response(['error' => 'invalid_client'], 401)],
    'rate limited' => [fn () => Http::response([], 429)],
    'not found' => [fn () => Http::response([], 404)],
    'html body' => [fn () => Http::response('<html></html>')],
    'no apps' => [fn () => Http::response(['ok' => true])],
    'apps is an object' => [fn () => Http::response(['apps' => ['mail' => []]])],
    'connection error' => [fn () => Http::failedConnection('connection refused')],
]);

it('answers 502 when the client is not configured', function (): void {
    Http::fake();
    config()->set('reducates-account-sso.client.secret', null);

    $this->actingAs(launcherUser())->get('/reducates-account/launcher')->assertStatus(502);

    Http::assertNothingSent();
});

it('serves both routes under the default prefix', function (): void {
    Http::fake(['account.test/oauth/launcher' => Http::response(['apps' => []])]);
    launcherAccess();

    expect(route('reducates-account.launcher', [], false))->toBe('/reducates-account/launcher')
        ->and(route('reducates-account.launcher.access', [], false))->toBe('/reducates-account/launcher/access');

    probe(probeBody(), '/reducates-account/launcher/access')->assertOk();
    $this->actingAs(launcherUser())->get('/reducates-account/launcher')->assertOk();
});

it('registers routes from the launcher config', function (array $launcher, bool $registered, array $middleware): void {
    Route::setRoutes(new RouteCollection);
    config()->set('reducates-account-sso.launcher', $launcher);
    config()->set('reducates-account-sso.routes.prefix', 'sso');

    (new ReducatesAccountSsoServiceProvider(app()))->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('reducates-account.launcher'))->toBe($registered)
        ->and(Route::has('reducates-account.launcher.access'))->toBe($registered)
        ->and(Route::getRoutes()->getByName('reducates-account.launcher')?->gatherMiddleware() ?? [])->toBe($middleware);
})->with([
    'defaults for a partial config' => [['access' => null], true, ['web', 'throttle:60,1']],
    'custom middleware' => [['middleware' => ['web', 'hydrate']], true, ['web', 'hydrate']],
    'disabled' => [['enabled' => false], false, []],
]);

// ---------------------------------------------------------------------------
// Client (contract A)
// ---------------------------------------------------------------------------

it('calls the launcher endpoint with a five second timeout', function (): void {
    $seen = [];
    Http::fake(function (ClientRequest $request, array $options) use (&$seen) {
        $seen = $options;

        return Http::response(['apps' => []]);
    });

    expect(app(ReducatesAccountClient::class)->launcher(LAUNCHER_SUB))->toBe([])
        ->and($seen['timeout'])->toBe(5)
        ->and($seen['connect_timeout'])->toBe(5);
});

it('throws when the launcher response has no app list', function (): void {
    Http::fake(['account.test/oauth/launcher' => Http::response(['apps' => 'nope'])]);

    app(ReducatesAccountClient::class)->launcher(LAUNCHER_SUB);
})->throws(RequestFailed::class);

it('requires client credentials for the launcher endpoint', function (): void {
    config()->set('reducates-account-sso.client.id', '');

    app(ReducatesAccountClient::class)->launcher(LAUNCHER_SUB);
})->throws(ConfigurationInvalid::class);

// ---------------------------------------------------------------------------
// Blade component
// ---------------------------------------------------------------------------

function launcherHtml(string $template = '<x-reducates-account::launcher />', ?Authenticatable $user = null): string
{
    test()->withViewErrors([]);
    test()->actingAs($user ?? launcherUser());

    return trim((string) test()->blade($template));
}

it('renders nothing for guests', function (): void {
    $this->withViewErrors([]);

    expect(trim((string) $this->blade('<x-reducates-account::launcher />')))->toBe('');
});

it('renders nothing without a server url or when disabled', function (string $key, mixed $value): void {
    config()->set("reducates-account-sso.{$key}", $value);

    expect(launcherHtml())->toBe('');
})->with([
    'no server url' => ['server.base_url', null],
    'blank server url' => ['server.base_url', ''],
    'disabled' => ['launcher.enabled', false],
]);

it('renders nothing when the launcher route is not registered', function (): void {
    Route::setRoutes(new RouteCollection);

    expect(launcherHtml())->toBe('');
});

it('renders the script and element in a wire:ignore wrapper with reserved space', function (): void {
    config()->set('reducates-account-sso.server.base_url', 'https://account.test/');

    $html = launcherHtml();

    expect($html)->not->toContain('nonce');
    expect($html)
        ->toStartWith('<div')
        ->toContain('wire:ignore')
        ->toContain('width:40px;height:40px')
        ->toMatch('#<script src="https://account\.test/launcher/launcher\.js" defer\s*></script>#')
        ->toContain('<reducates-launcher src="/reducates-account/launcher"></reducates-launcher>');
});

it('passes the nonce to the script and other attributes to the wrapper', function (): void {
    config()->set('reducates-account-sso.launcher.script_path', 'assets/launcher.js');

    $html = launcherHtml('<x-reducates-account::launcher nonce="abc123" class="ms-2" data-test="launcher" />');

    expect($html)->not->toMatch('/<div[^>]*nonce=/');
    expect($html)
        ->toMatch('#<script src="https://account\.test/assets/launcher\.js" defer\s+nonce="abc123"\s*></script>#')
        ->toContain('class="ms-2"')
        ->toContain('data-test="launcher"');
});
