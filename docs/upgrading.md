# Upgrading

## 0.6: `raccount` names removed

Version 0.6.0 renames everything that was still called `raccount`. The old names have no aliases, so update the application in the same change as the package.

| What | Before | From 0.6.0 |
| --- | --- | --- |
| Namespace | `Raccount\Sso` | `ReducatesAccount\Sso` |
| Facade | `Raccount` | `ReducatesAccount` |
| Client, exception | `RaccountClient`, `RaccountException` | `ReducatesAccountClient`, `ReducatesAccountException` |
| Account model | `Models\RaccountAccount` | `Models\LinkedAccount` |
| Webhook event model | `Models\RaccountWebhookEvent` | `Models\ReducatesAccountWebhookEvent` |
| Status middleware | `EnsureRaccountAccountActive` | `EnsureReducatesAccountActive` |
| Middleware aliases | `raccount.active`, `.exclusive`, `.silent` | `reducates-account.active`, `.exclusive`, `.silent` |
| Config | `config/raccount-sso.php` | `config/reducates-account-sso.php` |
| Publish tags | `raccount-sso-*` | `reducates-account-sso-*` |
| Environment | `RACCOUNT_SSO_*` | `REDUCATES_ACCOUNT_SSO_*` |
| Route names | `raccount.*` | `reducates-account.*` |
| Route paths | `/raccount/*` | `/reducates-account/*` |
| Commands | `raccount:*` | `reducates-account:*` |
| Blade | `<x-raccount::…>`, `views/vendor/raccount` | `<x-reducates-account::…>`, `views/vendor/reducates-account` |
| Tables | `raccount_accounts`, `raccount_webhook_events` | `reducates_account_accounts`, `reducates_account_webhook_events` |
| Column | `raccount_sub` | `reducates_account_sub` |
| Cookies | `raccount_sso_checked`, `raccount_sso_epoch` | `reducates_account_sso_checked`, `reducates_account_sso_epoch` |
| Webhook headers | `X-RAccount-*` | `X-Reducates-Account-*` |

The published migrations changed in place. A database that already holds data needs its own migration to rename the two tables and the column.

On the Reducates Account server, before deploying the application:

1. Register the redirect URI `https://your-app/reducates-account/callback`.
2. Point the webhook endpoint at `/reducates-account/webhook`.
3. Set the launcher access path to `/reducates-account/launcher/access`.
4. Set the hint cookie name (`SSO_HINT_COOKIE_NAME`) to `reducates_account_sso_epoch`. While the names differ, instant silent sign-in checks fall back to the cooldown.

## Reducates Account package name

The renamed package is `reducates-account/sdk`. The initial release target is `v0.4.0`. The existing PHP namespace, route names, configuration keys, and migrations continue to work in this release.

After the new version is available in Packagist, replace the old Composer requirement with the new one in a single dependency resolution. Verify that the lockfile contains only one of the two SDK packages. Their Laravel providers and PHP autoload namespaces overlap.

```sh
composer remove reducates-account/laravel-sso --no-update
composer require reducates-account/sdk:^0.4 --no-update
composer update reducates-account/laravel-sso reducates-account/sdk
```

Keep the legacy redirect URI registered until sign-in has been verified with the branded route. Preserve the old webhook URL during the retry window. New `REDUCATES_ACCOUNT_SSO_*` environment variables take precedence over their `RACCOUNT_SSO_*` equivalents.

For release preparation, run `composer validate --strict` and `composer test` on the supported PHP runtime. Once the checked release commit is on the SDK repository's default branch, tag it as `v0.4.0` and submit the repository for the new package name in Packagist. Confirm that both the new tag and the previous package's locked release resolve before updating consumers.

## Current version

The release line for `reducates-account/sdk` starts at **0.4.0**. See [CHANGELOG.md](../CHANGELOG.md)
for the complete, dated history of changes.

## Upgrade policy

- The package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html). In brief:
  - **Patch** (`1.0.x`) — bug fixes and internal improvements; drop-in replacement.
  - **Minor** (`1.x`) — backwards-compatible additions: new config keys, new events, new command
    options. Existing behavior and public APIs are unchanged.
  - **Major** (`x.0`) — breaking changes: removed/renamed config keys, changed route names or
    payload shapes, raised minimum PHP/Laravel versions.
- **Config keys are only ever added, and always with safe defaults.** After upgrading, re-run
  `php artisan vendor:publish --tag=reducates-account-sso-config --force` (or merge by hand) to pick up new
  keys — the package's merged defaults keep old installations working even without republishing.
- **Migrations are additive within a major version.** After upgrading, run
  `php artisan vendor:publish --tag=reducates-account-sso-migrations` and `php artisan migrate` to pick up
  any new tables or columns.
- **Event class names, method signatures on `ReducatesAccountClient` / `TokenService`, and route names**
  (`reducates-account.login`, `reducates-account.callback`, `reducates-account.logout`) are treated as public API; they
  change only in a major release and will be called out here.

## General upgrade steps

1. Read the relevant sections of the [changelog](../CHANGELOG.md) for the version(s) you are
   crossing.
2. `composer update reducates-account/sdk`.
3. Republish and review config and migrations (see above), then `php artisan migrate`.
4. Run `php artisan reducates-account:check` — it verifies configuration, database tables, and server
   connectivity, and prints a per-check hint for anything that regressed.
5. Run your test suite and exercise a full login → logout cycle in staging before deploying.

## Upgrade policy for security fixes

Security fixes may be released as patches on the current and immediately previous minor lines,
bypassing the normal cadence. Subscribe to releases on GitHub to hear about them; the reporting
process is described in [security.md](security.md) and the README.
