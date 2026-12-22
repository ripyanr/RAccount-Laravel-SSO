<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Raccount\Sso\Http\Middleware\AttemptSilentSsoLogin;
use Raccount\Sso\Tests\Fixtures\User;

beforeEach(function (): void {
    Route::middleware(['web', 'raccount.silent'])->group(static function (): void {
        Route::get('/docs', fn () => 'docs')->name('docs');
        Route::post('/docs', fn () => 'posted')->name('docs.post');
        Route::get('/app.js', fn () => 'js');
        Route::get('/style.css', fn () => 'css');
        Route::get('/logo.png', fn () => 'png');
        Route::get('/login', fn () => 'login')->name('login');
        Route::get('/register', fn () => 'register')->name('register');
        Route::get('/logout', fn () => 'logout')->name('logout');
        Route::get('/forgot-password', fn () => 'forgot');
        Route::get('/reset-password/tok', fn () => 'reset');
        Route::get('/admin/login', fn () => 'admin-login');
        Route::get('/workspace/login', fn () => 'workspace-login');
        Route::get('/api/v1/items', fn () => 'api');
        Route::get('/webhooks/stripe', fn () => 'webhook');
        Route::get('/internal/ping', fn () => 'internal');
        Route::get('/livewire/update', fn () => 'livewire');
        Route::get('/up', fn () => 'up');
        Route::get('/health', fn () => 'health');
        Route::get('/sanctum/csrf-cookie', fn () => 'csrf');
        Route::get('/public/page', fn () => 'public');
    });
});

it('redirects guests on eligible HTML GET requests to raccount.silent', function (): void {
    $this->get('/docs?tab=api', ['Accept' => 'text/html'])
        ->assertRedirect(route('raccount.silent', ['next' => '/docs?tab=api']));
});

it('skips when silent sso is disabled or unconfigured', function (): void {
    config()->set('raccount-sso.silent.enabled', false);
    $this->get('/docs', ['Accept' => 'text/html'])->assertOk();

    config()->set('raccount-sso.silent.enabled', true);
    config()->set('raccount-sso.server.base_url', null);
    $this->get('/docs', ['Accept' => 'text/html'])->assertOk();

    config()->set('raccount-sso.server.base_url', 'https://account.test');
    config()->set('raccount-sso.client.id', '');
    $this->get('/docs', ['Accept' => 'text/html'])->assertOk();
});

it('skips authenticated users and non-GET requests', function (): void {
    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);

    $this->actingAs($user)->get('/docs', ['Accept' => 'text/html'])->assertOk();
    $this->post('/docs', [], ['Accept' => 'text/html'])->assertOk();
});

it('skips JSON, AJAX, Livewire, Inertia, non-navigate Sec-Fetch-Mode, and non-HTML Accept requests', function (): void {
    $this->get('/docs', ['Accept' => 'application/json'])->assertOk();
    $this->get('/docs', ['Accept' => 'text/plain'])->assertOk();
    $this->get('/docs', ['Accept' => 'text/html', 'X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    $this->get('/docs', ['Accept' => 'text/html', 'X-Livewire' => 'true'])->assertOk();
    $this->get('/docs', ['Accept' => 'text/html', 'X-Inertia' => 'true'])->assertOk();
    $this->get('/docs', ['Accept' => 'text/html', 'Sec-Fetch-Mode' => 'cors'])->assertOk();
});

it('skips bots, crawlers, and static asset extensions', function (): void {
    $this->get('/docs', ['Accept' => 'text/html', 'User-Agent' => 'Googlebot/2.1'])->assertOk();
    $this->get('/docs', ['Accept' => 'text/html', 'User-Agent' => 'curl/8.5.0'])->assertOk();
    $this->get('/app.js', ['Accept' => 'text/html'])->assertOk();
    $this->get('/style.css', ['Accept' => 'text/html'])->assertOk();
    $this->get('/logo.png', ['Accept' => 'text/html'])->assertOk();
});

it('skips auth routes, common non-html paths, and configured silent.except patterns', function (): void {
    config()->set('raccount-sso.silent.except', ['/public/*']);

    foreach ([
        '/login',
        '/register',
        '/logout',
        '/forgot-password',
        '/reset-password/tok',
        '/admin/login',
        '/workspace/login',
        '/api/v1/items',
        '/webhooks/stripe',
        '/internal/ping',
        '/livewire/update',
        '/up',
        '/health',
        '/sanctum/csrf-cookie',
        '/public/page',
    ] as $path) {
        $this->get($path, ['Accept' => 'text/html'])->assertOk();
    }
});

it('skips during cooldown when raccount_sso_checked is set and no newer epoch exists', function (): void {
    $this->withUnencryptedCookie('raccount_sso_checked', '0')
        ->get('/docs', ['Accept' => 'text/html'])
        ->assertOk();

    $this->withUnencryptedCookie('raccount_sso_checked', 'abc12345')
        ->withUnencryptedCookie('raccount_sso_epoch', 'abc12345')
        ->get('/docs', ['Accept' => 'text/html'])
        ->assertOk();
});

it('bypasses cooldown immediately when raccount_sso_epoch differs from raccount_sso_checked', function (): void {
    $this->withUnencryptedCookie('raccount_sso_checked', '0')
        ->withUnencryptedCookie('raccount_sso_epoch', 'deadbeef01234567')
        ->get('/docs?tab=api', ['Accept' => 'text/html'])
        ->assertRedirect(route('raccount.silent', ['next' => '/docs?tab=api']));

    $this->withUnencryptedCookie('raccount_sso_checked', 'old-epoch-000001')
        ->withUnencryptedCookie('raccount_sso_epoch', 'new-epoch-000002')
        ->get('/docs', ['Accept' => 'text/html'])
        ->assertRedirect(route('raccount.silent', ['next' => '/docs']));
});

it('skips sdk routes by path and route name', function (): void {
    $middleware = new AttemptSilentSsoLogin;

    foreach (['/raccount/redirect', '/raccount/register', '/raccount/silent', '/raccount/error', '/reducates-account/callback'] as $path) {
        $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
        $response = $middleware->handle($request, static fn () => response('ok'));

        expect($response->getStatusCode())->toBe(200);
    }
});
