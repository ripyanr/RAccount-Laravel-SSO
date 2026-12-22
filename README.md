# reducates-account/sdk

See [the upgrade and release guide](docs/upgrading.md) for the package-name migration.

[![run-tests](https://github.com/ripyanr/reducates-account-sdk-laravel/actions/workflows/run-tests.yml/badge.svg)](https://github.com/ripyanr/reducates-account-sdk-laravel/actions/workflows/run-tests.yml)
[![Packagist](https://img.shields.io/packagist/v/reducates-account/sdk.svg)](https://packagist.org/packages/reducates-account/sdk)

Single Sign-On client SDK for [Reducates Account](https://account.reducates.com) — the Reducates ecosystem
identity provider. Implements the full OAuth 2.0 authorization-code + PKCE flow, refresh-token
rotation, signed webhooks, and the M2M directory lookup for Laravel 13 applications.

## Features

- **Login flow**: redirect → callback → local session login, with CSRF `state` and PKCE S256 enforced.
- **User resolution**: links or provisions local users keyed on the stable `sub` claim; auto-links
  verified emails; fully customizable resolver.
- **Token lifecycle**: encrypted at-rest storage, rotation-aware refresh (`invalid_grant` = logout,
  never retry), best-effort revocation on logout.
- **Webhooks**: HMAC-SHA256 signature verification, ±5 min replay window, event-id deduplication,
  Laravel events for user created/updated/suspended/reactivated/deleted, plus `user.signed_out`
  (back-channel logout).
- **Directory sync**: client-credentials M2M token with caching, cursor pagination,
  `DirectoryUserRetrieved` event stream, `raccount:directory:sync` command.
- **Ops**: `raccount:check` diagnostics command, status middleware, exclusive-SSO middleware.
- **Octane-ready**: no static state; tokens in encrypted columns; machine tokens in your cache store.

## Requirements

- PHP 8.3+
- Laravel 13
- A confidential Reducates Account client (client id/secret + registered redirect URI)

## Installation

```bash
composer require reducates-account/sdk
php artisan vendor:publish --tag=raccount-sso-config
php artisan vendor:publish --tag=raccount-sso-migrations
php artisan migrate
```

The service provider and `Raccount` facade are auto-discovered.

## Quickstart

1. Ask the Reducates Account admin to register your application (name, logo, redirect URI
   `https://your-app/raccount/callback`, scopes `profile email`, confidential client).
2. Configure your environment:

```env
RACCOUNT_SSO_SERVER_URL=https://account.reducates.com
RACCOUNT_SSO_CLIENT_ID=your-client-id
RACCOUNT_SSO_CLIENT_SECRET=your-client-secret
RACCOUNT_SSO_REDIRECT_URI=https://your-app/raccount/callback
```

> `RACCOUNT_SSO_SERVER_URL` is **not** hardcoded — `https://account.reducates.com` above is the
> built-in default. Omit the variable to use it, or point it at whichever Reducates Account instance
> serves this deployment (staging or private); any HTTPS base URL works.

3. Add a login button to your login page:

```blade
<x-raccount::button class="btn btn-primary" />
```

4. (Optional) force SSO-only authentication by appending the middleware to your `web` group:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->web(append: [
        \Raccount\Sso\Http\Middleware\RedirectAuthRoutesToSso::class,
        \Raccount\Sso\Http\Middleware\EnsureRaccountAccountActive::class,
    ]);
})
```

and enable enforcement in `config/raccount-sso.php` (there is no env var for this key):

```php
'middleware' => ['enforce_status' => true],
```

5. Verify your setup:

```bash
php artisan raccount:check
```

## App launcher

A grid menu that lists the Reducates products the signed-in user can open. Reducates Account serves
the element, its icons and the product list; each application only answers whether a user has access.

1. Implement the access rule. Return the path to open, or `null` for no access:

```php
namespace App\Sso;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Raccount\Sso\Contracts\LauncherAccess;

final class ProductLauncherAccess implements LauncherAccess
{
    public function pathFor(?Authenticatable $user, string $sub): ?string
    {
        // $user is null when this identity has not signed in here yet.
        return $user instanceof User && $user->canManageMail() ? '/admin' : null;
    }
}
```

2. Register it in `config/raccount-sso.php`. Without an `access` class the application is listed for
   nobody:

```php
'launcher' => [
    'access' => \App\Sso\ProductLauncherAccess::class,
],
```

3. Render the menu in your top bar:

```blade
<x-raccount::launcher />
```

The component renders nothing for guests or when no server URL is configured. It accepts a `nonce`
for the script tag and passes other attributes to its 40px wrapper.

`pathFor()` answers a server-to-server request, so there is no session or authenticated user. A
linked identity that is suspended or deleted here, or whose local user no longer exists (soft
deletes included), is denied before your class runs. The path must start with a single `/` and
contain no backslash or control characters.

| Route | Name | Caller |
| --- | --- | --- |
| `GET /raccount/launcher` | `raccount.launcher` | The element, with the user's session |
| `POST /raccount/launcher/access` | `raccount.launcher.access` | Reducates Account, signed with your client secret |

Both follow `routes.prefix` (with the `reducates-account` alias under the default prefix) and are
controlled by `launcher.enabled`, not `routes.enabled`.

If your application loads the client credentials or server URL in a middleware (for example from
database settings), add it to **both** stacks. Keep the throttle entries when you override them:

```php
'launcher' => [
    'access' => \App\Sso\ProductLauncherAccess::class,
    'middleware' => ['web', \App\Http\Middleware\HydrateSsoConfig::class, 'throttle:60,1'],
    'access_middleware' => [\App\Http\Middleware\HydrateSsoConfig::class, 'throttle:600,1,launcher-access'],
],
```

The third throttle argument gives the probe its own counter. Without it, Laravel counts probes and
webhooks from the Reducates Account address together.

With a Content Security Policy, allow the Reducates Account origin in `script-src` and `img-src`.

## Documentation

- [Installation](docs/installation.md)
- [Configuration reference](docs/configuration.md)
- [Login/logout flow](docs/login-flow.md)
- [Webhooks](docs/webhooks.md)
- [Directory sync](docs/directory-sync.md)
- [Security model](docs/security.md)
- [Octane notes](docs/octane.md)
- [Upgrading](docs/upgrading.md)

## Security

If you discover a security vulnerability, please review [docs/security.md](docs/security.md) and
report it privately using this repository's *Report a vulnerability* feature (the **Security**
tab → **Report a vulnerability**, i.e. [GitHub private security advisories](https://docs.github.com/en/code-security/security-advisories/guidance-on-reporting-and-writing-information-about-vulnerabilities/privately-reporting-a-security-vulnerability)) — do not open a public issue.

## License

The MIT License (MIT). See [LICENSE](LICENSE) for more information.
