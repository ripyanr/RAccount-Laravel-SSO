<?php

use App\Models\User;
use Raccount\Sso\Resolvers\DefaultUserResolver;

return [

    /*
    |----------------------------------------------------------------------
    | Reducates Account server
    |----------------------------------------------------------------------
    */

    'server' => [
        // Required: set per deployment via REDUCATES_ACCOUNT_SSO_SERVER_URL (or legacy RACCOUNT_SSO_SERVER_URL).
        'base_url' => env('REDUCATES_ACCOUNT_SSO_SERVER_URL', env('RACCOUNT_SSO_SERVER_URL')),
        'authorize_path' => '/oauth/authorize',
        'token_path' => '/oauth/token',
        'introspect_path' => '/oauth/introspect',
        'revoke_path' => '/oauth/revoke',
        'logout_path' => '/oauth/logout',
        'account_path' => '/account',
        'security_path' => '/account/security',
        'danger_path' => '/account/danger',
        'forgot_password_path' => '/forgot-password',
        'userinfo_path' => '/api/v1/userinfo',
        'ping_path' => '/api/v1/ping',
        'directory_path' => '/api/v1/directory/users',
        'launcher_path' => '/oauth/launcher',

        // Allow plain http outside local environments. Never enable in production.
        'allow_insecure' => env('REDUCATES_ACCOUNT_SSO_ALLOW_INSECURE', env('RACCOUNT_SSO_ALLOW_INSECURE', false)),
    ],

    /*
    |----------------------------------------------------------------------
    | OAuth client credentials (issued by the Reducates Account admin)
    |----------------------------------------------------------------------
    */

    'client' => [
        'id' => env('REDUCATES_ACCOUNT_SSO_CLIENT_ID', env('RACCOUNT_SSO_CLIENT_ID')),
        'secret' => env('REDUCATES_ACCOUNT_SSO_CLIENT_SECRET', env('RACCOUNT_SSO_CLIENT_SECRET')),
        'redirect_uri' => env('REDUCATES_ACCOUNT_SSO_REDIRECT_URI', env('RACCOUNT_SSO_REDIRECT_URI')),
    ],

    // OAuth scopes requested during the authorization code flow.
    'scopes' => ['profile', 'email'],

    // Optional `prompt` parameter forwarded to /oauth/authorize (e.g. "consent").
    'prompt' => env('REDUCATES_ACCOUNT_SSO_PROMPT', env('RACCOUNT_SSO_PROMPT')),

    // "optional": SSO routes coexist with local auth.
    // "exclusive": middleware alias `raccount.exclusive` can take over local auth routes.
    'mode' => 'optional',

    /*
    |----------------------------------------------------------------------
    | Routes
    |----------------------------------------------------------------------
    */

    'routes' => [
        'enabled' => true,
        'prefix' => 'raccount',
        'middleware' => ['web'],
        'logout_enabled' => true,
    ],

    /*
    |----------------------------------------------------------------------
    | App launcher
    |----------------------------------------------------------------------
    | The grid menu rendered by <x-raccount::launcher />. `access` names a
    | class implementing Raccount\Sso\Contracts\LauncherAccess; while it is
    | null this application is not listed for anyone. Both routes live under
    | routes.prefix. If client credentials are loaded by a middleware, add it
    | to both stacks.
    */

    'launcher' => [
        'enabled' => true,
        'access' => null,

        // Browser route: needs the session that identifies the user.
        'middleware' => ['web', 'throttle:60,1'],

        // Signed server-to-server probe: no session or CSRF. The third
        // throttle argument keeps its counter apart from the webhook route,
        // which Reducates Account calls from the same address.
        'access_middleware' => ['throttle:600,1,launcher-access'],

        // Path of the element's script on the Reducates Account server.
        'script_path' => '/launcher/launcher.js',
    ],

    /*
    |----------------------------------------------------------------------
    | Webhooks
    |----------------------------------------------------------------------
    */

    'webhooks' => [
        'enabled' => false,
        'path' => 'raccount/webhook',
        'middleware' => ['throttle:60,1'],

        // Supports an array so the secret can be rotated without downtime.
        'secrets' => array_filter([
            env('REDUCATES_ACCOUNT_SSO_WEBHOOK_SECRET', env('RACCOUNT_SSO_WEBHOOK_SECRET')),
            env('REDUCATES_ACCOUNT_SSO_WEBHOOK_SECRET_PREVIOUS', env('RACCOUNT_SSO_WEBHOOK_SECRET_PREVIOUS')),
        ]),

        // Accepted clock skew for X-RAccount-Timestamp, in seconds.
        'tolerance' => 300,

        // Register the SDK's built-in status listener for webhook events.
        'listeners_enabled' => true,
    ],

    /*
    |----------------------------------------------------------------------
    | Directory sync (machine-to-machine)
    |----------------------------------------------------------------------
    */

    'directory' => [
        'enabled' => env('REDUCATES_ACCOUNT_SSO_DIRECTORY_ENABLED', env('RACCOUNT_SSO_DIRECTORY_ENABLED', false)),
        'scope' => 'sync:read',
        'cache_store' => null,
        'page_limit' => 200,
    ],

    /*
    |----------------------------------------------------------------------
    | Local user resolution
    |----------------------------------------------------------------------
    */

    'user' => [
        'model' => env('REDUCATES_ACCOUNT_SSO_USER_MODEL', env('RACCOUNT_SSO_USER_MODEL', User::class)),
        'resolver' => DefaultUserResolver::class,

        // Reject logins whose Reducates Account email is not verified.
        'require_verified_email' => true,

        // Automatically link an existing local account when the verified
        // Reducates Account email matches. Disable to require manual linking.
        'auto_link_verified_email' => true,

        'email_column' => 'email',

        // Local column => UserInfo property applied when provisioning users.
        'attributes' => ['name' => 'name', 'email' => 'email'],
    ],

    /*
    |----------------------------------------------------------------------
    | Redirects (after login/logout and on OAuth errors)
    | on_error is a route name.
    |----------------------------------------------------------------------
    */

    'redirects' => [
        'after_login' => '/home',
        'after_logout' => '/',
        'on_error' => 'raccount.error',
    ],

    /*
    |----------------------------------------------------------------------
    | Global single logout & silent auto-login
    |----------------------------------------------------------------------
    */

    'provider_name' => env('REDUCATES_ACCOUNT_SSO_PROVIDER_NAME', 'Reducates Account'),

    'logout' => [
        'global' => true,
        'post_logout_redirect_uri' => env('REDUCATES_ACCOUNT_SSO_POST_LOGOUT_REDIRECT_URI'),
    ],

    'silent' => [
        'enabled' => env('REDUCATES_ACCOUNT_SSO_SILENT_ENABLED', true),
        'cooldown_seconds' => (int) env('REDUCATES_ACCOUNT_SSO_SILENT_COOLDOWN', 300),
        'checked_cookie' => 'raccount_sso_checked',
        'hint_cookie' => 'raccount_sso_epoch',
        'except' => [],
    ],

    /*
    |----------------------------------------------------------------------
    | Exclusive mode: local auth route names taken over by the middleware.
    |----------------------------------------------------------------------
    */

    'exclusive' => [
        'routes' => ['login', 'register', 'password.request', 'password.reset', 'password.update'],
    ],

    /*
    |----------------------------------------------------------------------
    | Middleware behaviour
    | enforce_status toggles the `raccount.active` middleware check.
    |----------------------------------------------------------------------
    */

    'middleware' => [
        'enforce_status' => false,
    ],

    'button_label' => 'Login with Reducates Account',

    /*
    |----------------------------------------------------------------------
    | HTTP transport
    |----------------------------------------------------------------------
    */

    'http' => [
        'timeout' => 10,
        'connect_timeout' => 10,
        'attempts' => 3,
        'backoff_ms' => 200,
    ],
];
