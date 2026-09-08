# raccount/laravel-sso

[![run-tests](https://github.com/ripyanr/RAccount-Laravel-SSO/actions/workflows/run-tests.yml/badge.svg)](https://github.com/ripyanr/RAccount-Laravel-SSO/actions/workflows/run-tests.yml)
[![Packagist](https://img.shields.io/packagist/v/raccount/laravel-sso.svg)](https://packagist.org/packages/raccount/laravel-sso)
[![Downloads](https://img.shields.io/packagist/dt/raccount/laravel-sso)](https://packagist.org/packages/raccount/laravel-sso)
[![License](https://img.shields.io/packagist/l/raccount/laravel-sso)](LICENSE)

Single Sign-On client SDK for [RAccount](https://account.reducates.com) — the Reducates ecosystem
identity provider. One composer package turns a Laravel 13 application into an OAuth 2.0 relying
party: the full authorization-code + PKCE login flow, encrypted token storage with rotation-aware
refresh, signed webhooks (including back-channel logout), and the M2M directory lookup.

```text
Browser ──► your Laravel app ──► RAccount server
              │  redirect + callback routes, local session login
              │  tokens encrypted at rest, refresh w/ rotation
              │  signed webhooks ──► status sync + back-channel logout
```

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Quickstart](#quickstart)
- [What you get](#what-you-get)
- [Usage](#usage)
  - [Logging in](#logging-in)
  - [Logging out](#logging-out)
  - [Enforcing account status](#enforcing-account-status)
  - [Webhooks](#webhooks)
  - [Calling RAccount APIs for the user](#calling-raccount-apis-for-the-user)
  - [Directory sync](#directory-sync)
- [Artisan commands](#artisan-commands)
- [Configuration](#configuration)
- [Troubleshooting](#troubleshooting)
- [Documentation](#documentation)
- [Security](#security)
- [License](#license)

## Requirements

- PHP 8.3+, Laravel 13
- A **confidential** RAccount OAuth client (client id/secret + registered redirect URI) — issued by
  the RAccount admin when you register your application

## Installation

```bash
composer require raccount/laravel-sso
php artisan vendor:publish --tag=raccount-sso-migrations
php artisan migrate
```

The service provider and the `Raccount` facade are auto-discovered. Publishing the config is
optional — the package ships sensible defaults and merges them; publish `--tag=raccount-sso-config`
only when you want to change non-env settings, and `--tag=raccount-sso-views` to customize the
login button markup.

## Quickstart

1. **Register your application** with the RAccount admin: application name, logo, the redirect URI
   `https://your-app.example.com/raccount/callback`, scopes `profile email`, client type
   *confidential*. You receive a client id and secret.
2. **Set the environment variables:**

   ```env
   RACCOUNT_SSO_CLIENT_ID=your-client-id
   RACCOUNT_SSO_CLIENT_SECRET=your-client-secret
   RACCOUNT_SSO_REDIRECT_URI=https://your-app.example.com/raccount/callback
   ```

   `RACCOUNT_SSO_SERVER_URL` defaults to `https://account.reducates.com` — set it only when this
   deployment talks to a different RAccount instance (staging, private). Any HTTPS URL works.

3. **Add the login button** to your login page:

   ```blade
   <x-raccount::button class="btn btn-primary" />
   ```

   That's it — the button points at the package's `raccount.login` route and the whole
   redirect → consent → callback → local-login flow runs. Users are provisioned or linked
   automatically on first login (see [Logging in](#logging-in)).

4. **Show flow errors** where you render the login form. Every user-facing failure (consent
   rejected, unverified email, suspended account…) funnels into one flash key:

   ```blade
   @if (session('raccount-sso.error'))
       <div class="alert alert-danger" role="alert">{{ session('raccount-sso.error') }}</div>
   @endif
   ```

5. **Verify the setup:**

   ```bash
   php artisan raccount:check
   ```

   It checks config, routes, database tables, and the RAccount server's ping endpoint, and prints
   a fix hint for anything that fails.

Optional — make SSO the only way in and enforce server-side suspensions by appending both
middleware to your `web` group (`bootstrap/app.php`):

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->web(append: [
        \Raccount\Sso\Http\Middleware\RedirectAuthRoutesToSso::class,
        \Raccount\Sso\Http\Middleware\EnsureRaccountAccountActive::class,
    ]);
})
```

…and enable status enforcement in `config/raccount-sso.php` (no env var for this key):

```php
'middleware' => ['enforce_status' => true],
```

## What you get

**Routes** (prefix and middleware configurable, `routes.*`):

| Route | Name | Purpose |
| --- | --- | --- |
| `GET /raccount/redirect` | `raccount.login` | Starts the OAuth flow. |
| `GET /raccount/callback` | `raccount.callback` | Handles the authorization server's redirect. |
| `GET /raccount/logout` | `raccount.logout` | Local logout + best-effort token revocation. |
| `POST /raccount/webhook` | — | Signed webhook receiver (when `webhooks.enabled`). |

**Middleware aliases:**

| Alias | Behavior |
| --- | --- |
| `raccount.active` | When `middleware.enforce_status => true`: guests and unlinked local users pass; users whose linked RAccount account is `suspended`/`deleted` are logged out and redirected (`401` JSON on stateless routes). |
| `raccount.exclusive` | Redirects guests away from your local auth routes (names in `exclusive.routes`) to `raccount.login`. |

**Events** (all webhook events carry a `WebhookPayload`: `->sub()`, `->occurredAt`, `->actor`, `->data`, `->eventId`):

| Event class | Fired on |
| --- | --- |
| `Raccount\Sso\Events\WebhookReceived` | Every verified webhook delivery |
| `Raccount\Sso\Events\UserCreated` | `user.created` |
| `Raccount\Sso\Events\UserUpdated` | `user.updated` |
| `Raccount\Sso\Events\UserSuspended` | `user.suspended` |
| `Raccount\Sso\Events\UserReactivated` | `user.reactivated` |
| `Raccount\Sso\Events\UserDeleted` | `user.deleted` |
| `Raccount\Sso\Events\UserSignedOut` | `user.signed_out` — back-channel logout |
| `Raccount\Sso\Events\DirectoryUserRetrieved` | Directory sync, once per synced user |

## Usage

### Logging in

The callback maps the RAccount identity (`sub`, `name`, `email`, …) to a local user inside a
locked transaction, with this precedence:

1. Existing active link on `raccount_sub` → log the linked user in, refresh the profile snapshot.
2. First login, verified email matches an existing local user (case-insensitive) → auto-link and
   log in (disable via `user.auto_link_verified_email`).
3. Otherwise → **JIT-provision** a local user from `user.attributes` (`name`, `email` by default).

Suspended/deleted accounts and unverified emails are rejected with a user-facing flash message —
no exceptions leak. Need a different strategy (multi-tenant, manual approval, custom columns)?
Implement `Raccount\Sso\Contracts\UserResolver` and bind it via `user.resolver` — see the
[configuration reference](docs/configuration.md#custom-resolver).

### Logging out

`GET /raccount/logout` revokes the stored refresh + access tokens at the server (best-effort —
logout never fails because the identity server is down), clears the local token copies, logs the
user out, and redirects to `redirects.after_logout`.

Logging out of your app does **not** end the user's RAccount SSO session (it lives on the RAccount
domain). The reverse direction — the user signing out at RAccount ending your local session — is
what the `user.signed_out` webhook is for; see below.

### Enforcing account status

Combine three layers to react to server-side suspension/deletion within seconds:

1. **Webhooks** (`UpdateAccountStatus`, built-in) — propagates the server-side status into the
   `raccount_accounts` row.
2. **`raccount.active` middleware** with `middleware.enforce_status => true` — kills the local
   session on the user's next request.
3. **`raccount:logout`** — revokes the token grant at sign-out.

Details and trade-offs: [security.md](docs/security.md#session--token-lifetime).

### Webhooks

Enable and configure the secret:

```php
'webhooks' => ['enabled' => true],
```

```env
RACCOUNT_SSO_WEBHOOK_SECRET=whsec_...
```

Then ask the RAccount admin to point a webhook subscription at
`https://your-app.example.com/raccount/webhook`.

The package verifies the HMAC-SHA256 signature and timestamp window, deduplicates by event id
(at-least-once delivery, exactly-once effect), and dispatches the typed events listed
[above](#what-you-get). Your listeners must be idempotent and must not throw for normal
conditions (a throw answers `500` and the server retries for up to 6 hours):

```php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Raccount\Sso\Events\UserSignedOut;

// Back-channel logout: end the user's local session when they sign out
// of RAccount (database session driver).
Event::listen(UserSignedOut::class, function (UserSignedOut $event): void {
    $account = \Raccount\Sso\Models\RaccountAccount::query()
        ->where('raccount_sub', $event->payload->sub())
        ->first();

    if ($account !== null) {
        DB::table('sessions')->where('user_id', $account->user_id)->delete();
    }
});
```

Full contract — headers, retry ladder, secret rotation, pruning: [webhooks.md](docs/webhooks.md).

### Calling RAccount APIs for the user

The user's tokens are stored encrypted on the `raccount_accounts` row. When you need a live
access token, refresh it — and treat `invalid_grant` as "log out, never retry":

```php
use Illuminate\Support\Facades\Auth;
use Raccount\Sso\Exceptions\InvalidGrant;
use Raccount\Sso\Models\RaccountAccount;
use Raccount\Sso\Tokens\TokenService;

$account = RaccountAccount::query()->forUser($user)->firstOrFail();

try {
    $tokens = app(TokenService::class)->refresh($account);
    // $tokens->accessToken is valid for ~15 minutes; the stored refresh
    // token was rotated and persisted.
} catch (InvalidGrant $e) {
    Auth::logout();                     // family revoked server-side
    return redirect()->route('raccount.login');
}
```

The `Raccount` facade proxies the underlying `RaccountClient` (userinfo, introspection,
directory). Wire-level details: [login-flow.md](docs/login-flow.md).

### Directory sync

For machine-to-machine lookups (background jobs, admin tooling), request a client-credentials
client with the `sync:read` scope, then:

```env
RACCOUNT_SSO_DIRECTORY_ENABLED=true
```

```bash
php artisan raccount:directory:sync          # full snapshot
php artisan raccount:directory:sync --since=2026-09-01T00:00:00Z
```

Sync pages through the directory with a cached M2M token and emits
`DirectoryUserRetrieved` per user — see [directory-sync.md](docs/directory-sync.md).

## Artisan commands

| Command | Purpose |
| --- | --- |
| `raccount:check` | Diagnose configuration, database, and server connectivity; non-zero exit on failure (deploy-pipeline friendly). |
| `raccount:directory:sync {--since=}` | Pull the RAccount user directory (full or incremental). |
| `raccount:prune-webhooks {--days=30}` | Prune the webhook dedup/claim table. Schedule it daily. |

## Configuration

Required env vars are in the [Quickstart](#quickstart); the full env surface:

| Variable | Purpose |
| --- | --- |
| `RACCOUNT_SSO_SERVER_URL` | RAccount base URL (default: production `https://account.reducates.com`). |
| `RACCOUNT_SSO_CLIENT_ID` / `_SECRET` / `RACCOUNT_SSO_REDIRECT_URI` | Client credentials issued at registration. |
| `RACCOUNT_SSO_WEBHOOK_SECRET` (+ `_PREVIOUS` for rotation) | Webhook HMAC secrets. |
| `RACCOUNT_SSO_PROMPT` | Optional authorize prompt (e.g. `consent`). |
| `RACCOUNT_SSO_USER_MODEL` | Local user model (default `App\Models\User`). |
| `RACCOUNT_SSO_DIRECTORY_ENABLED` | Turn on directory sync. |
| `RACCOUNT_SSO_ALLOW_INSECURE` | Permit `http://` server URLs — **local env only**. |

Every key, default, and customization hook (resolver, attribute map, redirects, exclusive-mode
route list, HTTP timeouts): the [configuration reference](docs/configuration.md).

## Troubleshooting

- **Start with `php artisan raccount:check`** — each failed check prints a fix hint.
- **419 Page Expired on the callback** — normal after a refresh/replay; state and PKCE verifier
  are single-use. Start the flow again from the login button.
- **Login returns to the login page with a message** — check `raccount-sso.error`: usually a
  rejected consent, an unverified email, or a suspended account.
- **Clock-related webhook failures** — the timestamp window is ±300 s; sync your server's clock.
- Still stuck? The [docs index](#documentation) covers the wire protocol in detail.

## Documentation

| Doc | Contents |
| --- | --- |
| [Installation](docs/installation.md) | Setup, registering your app with RAccount, local development over `http://`. |
| [Configuration reference](docs/configuration.md) | Every config key and env var, custom resolvers, DB index advice. |
| [Login/logout flow](docs/login-flow.md) | Exact wire sequence, session keys, token refresh contract. |
| [Webhooks](docs/webhooks.md) | Wire format, verification, retries, back-channel logout, secret rotation. |
| [Directory sync](docs/directory-sync.md) | M2M client credentials, incremental sync, event stream. |
| [Security model](docs/security.md) | Threat model, replay protection, session/token lifetime. |
| [Octane notes](docs/octane.md) | Running under Laravel Octane. |
| [Upgrading](docs/upgrading.md) | Upgrade policy and steps between versions. |

## Security

If you discover a security vulnerability, please review [docs/security.md](docs/security.md) and
report it privately using this repository's *Report a vulnerability* feature (the **Security**
tab → **Report a vulnerability**, i.e. [GitHub private security advisories](https://docs.github.com/en/code-security/security-advisories/guidance-on-reporting-and-writing-information-about-vulnerabilities/privately-reporting-a-security-vulnerability)) — do not open a public issue.

## License

The MIT License (MIT). See [LICENSE](LICENSE) for more information.
