<?php

use Illuminate\Support\Facades\Route;
use ReducatesAccount\Sso\Models\LinkedAccount;
use ReducatesAccount\Sso\Tests\Fixtures\User;

beforeEach(function (): void {
    Route::get('/login', fn () => 'login')->name('login');
    Route::get('/protected', fn () => 'ok')->middleware(['web', 'reducates-account.active'])->name('protected');
});

it('lets guests through', function (): void {
    $this->get('/protected')->assertOk();
});

it('lets authenticated users with an active account through', function (): void {
    config()->set('reducates-account-sso.middleware.enforce_status', true);

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->id,
        'status' => LinkedAccount::STATUS_ACTIVE,
    ]);

    $this->actingAs($user)->get('/protected')->assertOk();
});

it('lets authenticated users without a reducates-account account through when enforcing status', function (): void {
    config()->set('reducates-account-sso.middleware.enforce_status', true);

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);

    $this->actingAs($user)->get('/protected')->assertOk();
});

it('logs out users whose reducates-account account is not active', function (): void {
    config()->set('reducates-account-sso.middleware.enforce_status', true);

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->id,
        'status' => LinkedAccount::STATUS_SUSPENDED,
    ]);

    $this->actingAs($user)->get('/protected')->assertRedirect(route('reducates-account.error'));
});

it('rejects stateless requests with a non-active account instead of failing on the missing session', function (): void {
    config()->set('reducates-account-sso.middleware.enforce_status', true);

    Route::get('/api/protected', fn () => 'ok')->middleware('reducates-account.active')->name('api.protected');

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->id,
        'status' => LinkedAccount::STATUS_DELETED,
    ]);

    $this->actingAs($user)->get('/api/protected')->assertStatus(401);
});

it('does not enforce status when disabled', function (): void {
    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->id,
        'status' => LinkedAccount::STATUS_SUSPENDED,
    ]);

    $this->actingAs($user)->get('/protected')->assertOk();
});

it('redirects guests away from local auth routes in exclusive mode', function (): void {
    config()->set('reducates-account-sso.exclusive.routes', [
        'login',
        'register',
        'password.request',
        'password.reset',
        'password.email',
        'password.update',
    ]);

    Route::middleware('reducates-account.exclusive')->group(static function (): void {
        Route::get('/login', fn () => 'login')->name('login');
        Route::get('/register', fn () => 'register')->name('register');
        Route::get('/forgot-password', fn () => 'forgot')->name('password.request');
        Route::get('/reset-password/{token}', fn () => 'reset')->name('password.reset');
        Route::post('/forgot-password', fn () => 'email')->name('password.email');
        Route::post('/reset-password', fn () => 'update')->name('password.update');
    });

    $this->get('/login')->assertRedirect(route('reducates-account.login'));
    $this->get('/login?next='.urlencode('/workspace/projects'))
        ->assertRedirect(route('reducates-account.login', ['next' => '/workspace/projects']));
    $this->get('/register')->assertRedirect(route('reducates-account.register'));
    $this->get('/register?next='.urlencode('/onboarding'))
        ->assertRedirect(route('reducates-account.register', ['next' => '/onboarding']));
    $this->get('/forgot-password')->assertRedirect('https://account.test/forgot-password');
    $this->get('/reset-password/tok')->assertRedirect('https://account.test/forgot-password');
    $this->post('/forgot-password')->assertRedirect('https://account.test/forgot-password');
    $this->post('/reset-password')->assertRedirect('https://account.test/forgot-password');
});

it('redirects password routes to reducates-account.error when base url is unconfigured', function (): void {
    config()->set('reducates-account-sso.server.base_url', null);
    config()->set('reducates-account-sso.exclusive.routes', ['password.request']);

    Route::middleware(['web', 'reducates-account.exclusive'])->group(static function (): void {
        Route::get('/forgot-password', fn () => 'forgot')->name('password.request');
    });

    $this->get('/forgot-password')
        ->assertRedirect(route('reducates-account.error'))
        ->assertSessionHas('reducates-account-sso.error');
});

it('leaves authenticated users on local auth routes in exclusive mode', function (): void {
    Route::middleware('reducates-account.exclusive')->group(static function (): void {
        Route::get('/login', fn () => 'login')->name('login');
    });

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);

    $this->actingAs($user)->get('/login')->assertOk();
});
