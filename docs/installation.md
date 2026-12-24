# Installation

This guide walks you through installing `reducates-account/sdk` into a Laravel 13 application and
registering your application with the Reducates Account identity provider.

## Requirements

- PHP 8.3 or newer
- Laravel 13
- A **confidential** Reducates Account OAuth client (a client id and client secret, with at least one
  registered redirect URI)

## 1. Install the package

```bash
composer require reducates-account/sdk
```

The service provider (`ReducatesAccount\Sso\ReducatesAccountSsoServiceProvider`) and the `ReducatesAccount` facade are
auto-discovered by Laravel — no manual registration is needed.

## 2. Publish the assets

```bash
php artisan vendor:publish --tag=reducates-account-sso-config
php artisan vendor:publish --tag=reducates-account-sso-migrations
php artisan vendor:publish --tag=reducates-account-sso-views
```

| Tag | Destination | Purpose |
| --- | --- | --- |
| `reducates-account-sso-config` | `config/reducates-account-sso.php` | Full configuration reference (optional — sensible defaults ship with the package) |
| `reducates-account-sso-migrations` | `database/migrations/` | Creates the `reducates_account_accounts` and `reducates_account_webhook_events` tables |
| `reducates-account-sso-views` | `resources/views/vendor/reducates-account` | The `<x-reducates-account::button />` Blade component, for customization |

Publishing the config is optional: the package merges its defaults, so you only need to publish it
when you want to change non-env settings. The migrations are required. The views only need
publishing if you want to override the built-in markup.

## 3. Run the migrations

```bash
php artisan migrate
```

Two tables are created:

- `reducates_account_accounts` — one row per linked Reducates Account identity: the morph link to your local user,
  the profile snapshot, the encrypted access/refresh tokens, and the account status
  (`active` / `suspended` / `deleted`).
- `reducates_account_webhook_events` — the webhook claim table used for replay protection (event-id
  deduplication) and at-least-once processing.

## 4. Register your application with the Reducates Account admin

Send the following to the administrator of your Reducates Account instance:

- **Application name** — shown to users on the consent screen.
- **Logo** — at least 64×64 pixels, PNG or SVG with a transparent background.
- **Redirect URI(s)** — the exact callback URL(s). The default package route is
  `https://your-app.example.com/reducates-account/callback`. URIs must be HTTPS (see
  [Local development](#local-development) for the one exception) and are matched exactly — no
  wildcards, no trailing-slash variants, no query strings.
- **Scopes** — `profile email` for the standard login flow.
- **Client type** — **confidential**. The package authenticates to the token endpoint with the
  client secret (HTTP Basic), so public clients are not supported.

The admin will issue a **client id** and **client secret**. The secret is shown once at creation —
store it immediately.

If you plan to use [directory sync](directory-sync.md), also request a client-credentials client
with the `sync:read` scope.

## 5. Configure your environment

```env
REDUCATES_ACCOUNT_SSO_SERVER_URL=https://account.reducates.com
REDUCATES_ACCOUNT_SSO_CLIENT_ID=your-client-id
REDUCATES_ACCOUNT_SSO_CLIENT_SECRET=your-client-secret
REDUCATES_ACCOUNT_SSO_REDIRECT_URI=https://your-app.example.com/reducates-account/callback
```

`REDUCATES_ACCOUNT_SSO_SERVER_URL` defaults to `https://account.reducates.com` — set it only when this
deployment talks to a different Reducates Account instance (staging or private). The remaining variables
are always required and are issued when your client is registered.

Optional variables:

```env
REDUCATES_ACCOUNT_SSO_PROMPT=consent
REDUCATES_ACCOUNT_SSO_WEBHOOK_SECRET=
REDUCATES_ACCOUNT_SSO_WEBHOOK_SECRET_PREVIOUS=
REDUCATES_ACCOUNT_SSO_DIRECTORY_ENABLED=false
REDUCATES_ACCOUNT_SSO_USER_MODEL=App\Models\User
REDUCATES_ACCOUNT_SSO_ALLOW_INSECURE=false
```

See the [configuration reference](configuration.md) for every key and its default.

## 6. Add the login button

In your login Blade template:

```blade
<x-reducates-account::button class="btn btn-primary" />
```

The component renders an `<a>` pointing at the package's `reducates-account.login` route. The label
defaults to `Login with Reducates Account` (config `button_label`) and can be overridden per instance via
the `label` prop.

## 7. Verify the installation

```bash
php artisan reducates-account:check
```

The command checks your configuration (server URL is HTTPS, client credentials and redirect URI
are set), that the callback route is registered, that both package tables exist, that webhook
secrets are configured when webhooks are enabled, and finally that the Reducates Account server answers its
ping endpoint. Every failed check prints a hint about how to fix it. Exit code is non-zero when any
check fails, so you can wire it into a deploy pipeline or a scheduled health probe.

## Local development

Reducates Account requires HTTPS redirect URIs in every non-local environment. For purely local development
against a loopback Reducates Account instance you may relax this in two places at once:

```env
REDUCATES_ACCOUNT_SSO_SERVER_URL=http://localhost:8080
REDUCATES_ACCOUNT_SSO_ALLOW_INSECURE=true
```

`REDUCATES_ACCOUNT_SSO_ALLOW_INSECURE` is **only honored when `APP_ENV=local`** — in any other environment
the package throws a `ConfigurationInvalid` exception if the server URL is not `https://`. Loopback
redirect URIs such as `http://127.0.0.1:8000/reducates-account/callback` are accepted by the Reducates Account
server for development clients only; never register them on a production client.

## Next steps

- [Configuration reference](configuration.md)
- [Login/logout flow](login-flow.md)
- [Webhooks](webhooks.md)
- [Directory sync](directory-sync.md)
- [Security model](security.md)
- [Octane notes](octane.md)
