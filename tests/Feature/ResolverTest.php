<?php

use Illuminate\Contracts\Auth\Authenticatable;
use ReducatesAccount\Sso\Client\Dto\UserInfo;
use ReducatesAccount\Sso\Contracts\UserResolver;
use ReducatesAccount\Sso\Exceptions\AccountLinkageDenied;
use ReducatesAccount\Sso\Exceptions\EmailNotVerified;
use ReducatesAccount\Sso\Models\LinkedAccount;
use ReducatesAccount\Sso\Tests\Fixtures\User;

function resolveUser(UserInfo $info): Authenticatable
{
    return app(UserResolver::class)->resolve($info);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function userInfo(array $overrides = []): UserInfo
{
    return UserInfo::fromClaimSet(array_merge([
        'sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'email_verified' => true,
    ], $overrides));
}

it('returns the linked user for an existing sub and refreshes the snapshot', function (): void {
    $user = User::create(['name' => 'Old Name', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->getAuthIdentifier(),
        'status' => LinkedAccount::STATUS_ACTIVE,
        'name' => 'Old Name',
    ]);

    $resolved = resolveUser(userInfo(['name' => 'New Name']));

    expect($resolved->id)->toBe($user->id);

    $account = LinkedAccount::query()->where('reducates_account_sub', '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0')->first();

    expect($account->name)->toBe('New Name')
        ->and($account->email)->toBe('budi@example.com');
});

it('denies login for a suspended linked account', function (): void {
    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => LinkedAccount::morphTypeFor($user),
        'user_id' => $user->getAuthIdentifier(),
        'status' => LinkedAccount::STATUS_SUSPENDED,
    ]);

    resolveUser(userInfo());
})->throws(AccountLinkageDenied::class);

it('removes a stale link whose local user no longer exists', function (): void {
    LinkedAccount::query()->create([
        'reducates_account_sub' => '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0',
        'user_type' => (new User)->getMorphClass(),
        'user_id' => 99999,
        'status' => LinkedAccount::STATUS_ACTIVE,
    ]);

    $resolved = resolveUser(userInfo());

    expect($resolved)->toBeInstanceOf(User::class)
        ->and($resolved->email)->toBe('budi@example.com')
        ->and(LinkedAccount::query()->where('user_id', 99999)->exists())->toBeFalse();
});

it('rejects an unverified email when required', function (): void {
    resolveUser(userInfo(['email_verified' => false]));
})->throws(EmailNotVerified::class);

it('rejects a missing email verification claim when required', function (): void {
    resolveUser(userInfo(['email' => null, 'email_verified' => null]));
})->throws(EmailNotVerified::class);

it('links an existing local user with a matching verified email', function (): void {
    $user = User::create(['name' => 'Budi', 'email' => 'BUDI@example.com']);

    $resolved = resolveUser(userInfo(['email' => 'budi@example.com']));

    expect($resolved->id)->toBe($user->id);

    expect(LinkedAccount::query()
        ->where('reducates_account_sub', '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0')
        ->where('user_id', $user->id)
        ->exists())->toBeTrue();
});

it('denies linking an existing email when auto-link is disabled', function (): void {
    config()->set('reducates-account-sso.user.auto_link_verified_email', false);
    User::create(['name' => 'Budi', 'email' => 'budi@example.com']);

    resolveUser(userInfo());
})->throws(AccountLinkageDenied::class);

it('refuses to auto-link an existing local user when the Reducates Account email is unverified', function (): void {
    config()->set('reducates-account-sso.user.require_verified_email', false);

    $user = User::create(['name' => 'Budi', 'email' => 'budi@example.com']);

    expect(fn () => resolveUser(userInfo(['email_verified' => false])))->toThrow(AccountLinkageDenied::class);

    expect(LinkedAccount::query()
        ->where('reducates_account_sub', '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0')
        ->where('user_id', $user->id)
        ->exists())->toBeFalse();
});

it('provisions a new local user with mapped attributes', function (): void {
    $resolved = resolveUser(userInfo());

    expect($resolved)->toBeInstanceOf(User::class)
        ->and($resolved->name)->toBe('Budi Santoso')
        ->and($resolved->email)->toBe('budi@example.com')
        ->and(LinkedAccount::query()->where('reducates_account_sub', $resolved ? '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0' : '')->exists())->toBeTrue();
});

it('honours a custom attribute map', function (): void {
    config()->set('reducates-account-sso.user.attributes', ['name' => 'name']);

    $resolved = resolveUser(userInfo());

    expect($resolved->name)->toBe('Budi Santoso')
        ->and($resolved->email)->toBeNull();
});
