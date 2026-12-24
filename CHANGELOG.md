# Changelog

All notable changes to `reducates-account/sdk` (formerly `raccount/laravel-sso`) will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `SECURITY.md` and `docs/README.md`. README and CONTRIBUTING now point at this repository and the Reducates Account identity server. The package remains MIT-licensed.

### Fixed

- `reducates-account.active` answers `401` instead of crashing with a 500 when it rejects a request without a session, such as an API route outside the `web` group.

## [0.6.0] - 2026-12-23

### Added

- App launcher: the `<x-reducates-account::launcher />` Blade component and the `ReducatesAccount\Sso\Contracts\LauncherAccess` contract deciding who is listed for your application.
- `GET /{prefix}/launcher` (`reducates-account.launcher`), the element's same-origin source, and `POST /{prefix}/launcher/access` (`reducates-account.launcher.access`), the signed access probe from Reducates Account.
- `ReducatesAccount::launcher($sub)` calling `POST /oauth/launcher` with one attempt and a 5 second timeout.
- `launcher` config key (`enabled`, `access`, `middleware`, `access_middleware`, `script_path`) and `server.launcher_path`.

Upgrading: the two routes are registered by default. Until `launcher.access` is set, the access probe denies everyone, so the application is not listed. Re-run `php artisan route:cache` if you cache routes. The launcher requires a Reducates Account server that provides `/oauth/launcher`.

### Changed

- **Breaking:** every `raccount` name is now `reducates-account`, with no aliases for the old names. This covers the namespace, classes, config file, routes, commands, views, cookies, tables, and columns. See the rename table in [docs/upgrading.md](docs/upgrading.md).

### Removed

- **Breaking:** the `RACCOUNT_SSO_*` environment fallbacks, the `/raccount/*` routes, and support for `X-RAccount-*` webhook headers.

## [0.5.0] - 2026-12-22

### Added

- Direct registration route (`GET /{prefix}/register`, `raccount.register`) sending `prompt=create`.
- Silent auto-login route (`GET /{prefix}/silent`, `raccount.silent`) sending `prompt=none&response_mode=query` and clean `login_required` handling in `CallbackController` with a host-only `raccount_sso_checked` cooldown cookie (no error flash).
- `AttemptSilentSsoLogin` middleware (`raccount.silent`) with bot/API/XHR/Livewire/Inertia/RSC/asset/excluded-path guards and optional `raccount_sso_epoch` instant-recheck booster.
- Dedicated non-loop error page and route (`GET /{prefix}/error`, `raccount.error`, `raccount::error` view).
- Signed RP-initiated global single logout (`POST /{prefix}/logout`) and `Raccount::logoutUrl()`, `accountUrl()`, `securityUrl()`, `dangerUrl()`, and `forgotPasswordUrl()` helpers (HMAC-SHA256 canonical signing payload).
- `RevokeRaccountTokensOnLogout` listener on `Illuminate\Auth\Events\Logout` so Filament and custom logout routes revoke stored OAuth tokens idempotently.
- `EncryptCookies::except` registration for plain `raccount_sso_checked` and `raccount_sso_epoch` cookies.

### Changed

- Removed hardcoded `https://account.reducates.com` default from `config/raccount-sso.php`; `server.base_url` now defaults to `null` and fails fast with `ConfigurationInvalid` when unconfigured.
- Changed `redirects.on_error` default to `'raccount.error'` and logout route method from `GET` to `POST`.
- Updated `RedirectAuthRoutesToSso` to preserve `?next=` on `login` and `register` redirects, send password routes to `Raccount::forgotPasswordUrl()`, and catch `ConfigurationInvalid` by redirecting to `raccount.error`.

## [0.2.0] - 2026-09-08

### Added

- Support for the `user.signed_out` webhook (back-channel logout): verified deliveries
  dispatch `Raccount\Sso\Events\UserSignedOut`. The built-in `UpdateAccountStatus` listener
  deliberately ignores the event — signing out of the RAccount session is not an
  account-status change — so register your own listener to end local sessions (see
  `docs/webhooks.md`).

## [0.1.0] - 2026-09-07

### Added

- Initial release.
- OAuth 2.0 authorization-code + PKCE (S256) login flow with CSRF `state`, registered at
  `GET /raccount/redirect`, `GET /raccount/callback`, and `GET /raccount/logout`.
- Configurable user resolution: JIT provisioning, verified-email auto-linking (case-insensitive),
  custom resolver contract (`Raccount\Sso\Contracts\UserResolver`).
- Token lifecycle: encrypted at-rest storage in `raccount_accounts`, refresh rotation with
  `invalid_grant` family revocation handling, best-effort revocation on logout.
- Signed webhooks (HMAC-SHA256) with replay protection (timestamp window + event-id dedupe table),
  `WebhookReceived` and per-type user events, built-in account status listener, and
  `raccount:prune-webhooks` command.
- Machine-to-machine directory sync with cached client-credentials token, cursor pagination,
  `DirectoryUserRetrieved` event stream, and `raccount:directory:sync {--since=}` command.
- Middleware aliases `raccount.active` (account status enforcement) and `raccount.exclusive`
  (local auth route takeover), plus exclusive-mode configuration.
- `raccount:check` diagnostics command covering configuration, database, and connectivity.
- `<x-raccount::button />` Blade component with publishable views
  (`raccount-sso-views` tag).
- Full documentation set under `docs/`.
