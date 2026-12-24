<?php

namespace ReducatesAccount\Sso\Client;

use Closure;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use ReducatesAccount\Sso\Client\Dto\DirectoryPage;
use ReducatesAccount\Sso\Client\Dto\IntrospectionResult;
use ReducatesAccount\Sso\Client\Dto\TokenPair;
use ReducatesAccount\Sso\Client\Dto\UserInfo;
use ReducatesAccount\Sso\Exceptions\ConfigurationInvalid;
use ReducatesAccount\Sso\Exceptions\InvalidGrant;
use ReducatesAccount\Sso\Exceptions\RateLimited;
use ReducatesAccount\Sso\Exceptions\RequestFailed;
use ReducatesAccount\Sso\Exceptions\TokenExchangeFailed;
use ReducatesAccount\Sso\Exceptions\UserInfoFailed;

class ReducatesAccountClient
{
    public function __construct(
        private readonly Factory $factory,
    ) {}

    public function ping(): bool
    {
        $response = $this->send(
            fn (): Response => $this->http()
                ->acceptJson()
                ->get($this->url('ping_path'))
        );

        return $response->status() === 200 && $response->json('status') === 'ok';
    }

    public function userinfo(string $accessToken): UserInfo
    {
        $response = $this->send(
            fn (): Response => $this->http()
                ->withToken($accessToken)
                ->acceptJson()
                ->get($this->url('userinfo_path'))
        );

        if (in_array($response->status(), [401, 403], true)) {
            throw new UserInfoFailed(
                (string) ($response->json('detail') ?? 'The userinfo endpoint rejected the token.'),
                $response->status(),
            );
        }

        return UserInfo::fromClaimSet((array) $response->json());
    }

    public function introspect(string $token, string $hint = 'access_token'): IntrospectionResult
    {
        $response = $this->send(
            fn (): Response => $this->http()
                ->withBasicAuth($this->clientId(), $this->clientSecret())
                ->asForm()
                ->post($this->url('introspect_path'), [
                    'token' => $token,
                    'token_type_hint' => $hint,
                ])
        );

        $this->assertOAuthResponse($response);

        return IntrospectionResult::fromVerdict((array) $response->json());
    }

    public function revoke(string $token, string $hint = 'refresh_token'): bool
    {
        $response = $this->send(
            fn (): Response => $this->http()
                ->withBasicAuth($this->clientId(), $this->clientSecret())
                ->asForm()
                ->post($this->url('revoke_path'), [
                    'token' => $token,
                    'token_type_hint' => $hint,
                ])
        );

        if (in_array($response->status(), [400, 401], true)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, scalar|null>  $extraParams
     */
    public function authorizationUrl(
        string $state,
        string $codeChallenge,
        ?string $prompt = null,
        array $extraParams = [],
    ): string {
        $filteredExtra = array_filter(
            $extraParams,
            static fn ($value): bool => $value !== null && $value !== '',
        );

        $core = array_filter([
            'response_type' => 'code',
            'client_id' => $this->clientId(),
            'redirect_uri' => (string) config('reducates-account-sso.client.redirect_uri'),
            'scope' => implode(' ', (array) config('reducates-account-sso.scopes', ['profile', 'email'])),
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt' => $prompt,
        ], static fn ($value): bool => $value !== null && $value !== '');

        $query = array_merge($filteredExtra, $core);

        return $this->url('authorize_path').'?'.http_build_query($query);
    }

    public function logoutUrl(?string $postLogoutRedirectUri = null, ?int $timestamp = null): string
    {
        $clientId = $this->clientId();
        $clientSecret = $this->clientSecret();
        $ts = $timestamp ?? time();
        $postLogout = $postLogoutRedirectUri ?? '';

        $canonical = "logout\n{$clientId}\n{$postLogout}\n{$ts}";
        $signature = hash_hmac('sha256', $canonical, $clientSecret);

        $query = array_filter([
            'client_id' => $clientId,
            'post_logout_redirect_uri' => $postLogout !== '' ? $postLogout : null,
            'ts' => (string) $ts,
            'sig' => $signature,
        ], static fn ($value): bool => $value !== null && $value !== '');

        return $this->url('logout_path', '/oauth/logout').'?'.http_build_query($query);
    }

    public function accountUrl(string $path = ''): string
    {
        if (trim($path) === '') {
            return $this->url('account_path', '/account');
        }

        return $this->baseUrl().'/'.ltrim(trim($path), '/');
    }

    public function securityUrl(): string
    {
        return $this->url('security_path', '/account/security');
    }

    public function dangerUrl(): string
    {
        return $this->url('danger_path', '/account/danger');
    }

    public function forgotPasswordUrl(): string
    {
        return $this->url('forgot_password_path', '/forgot-password');
    }

    public function exchangeCode(string $code, string $codeVerifier): TokenPair
    {
        $response = $this->tokenRequest([
            'grant_type' => 'authorization_code',
            'redirect_uri' => (string) config('reducates-account-sso.client.redirect_uri'),
            'code' => $code,
            'code_verifier' => $codeVerifier,
        ]);

        return TokenPair::fromTokenResponse((array) $response->json());
    }

    public function refresh(string $refreshToken): TokenPair
    {
        $response = $this->tokenRequest([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);

        return TokenPair::fromTokenResponse((array) $response->json());
    }

    public function clientCredentialsToken(string $scope): TokenPair
    {
        $response = $this->tokenRequest([
            'grant_type' => 'client_credentials',
            'scope' => $scope,
        ]);

        return TokenPair::fromTokenResponse((array) $response->json());
    }

    public function directoryPage(
        string $accessToken,
        ?string $cursor = null,
        ?DateTimeInterface $updatedSince = null,
        ?int $limit = null,
    ): DirectoryPage {
        $response = $this->send(
            fn (): Response => $this->http()
                ->withToken($accessToken)
                ->acceptJson()
                ->get($this->url('directory_path'), array_filter([
                    'cursor' => $cursor,
                    'updated_since' => $updatedSince?->format(DateTimeInterface::ATOM),
                    'limit' => $limit,
                ], static fn ($value): bool => $value !== null && $value !== ''))
        );

        if (! $response->successful()) {
            throw new RequestFailed("Reducates Account directory request failed (HTTP {$response->status()}).");
        }

        return DirectoryPage::fromResponse((array) $response->json());
    }

    /**
     * The app launcher entries for one user. A single short attempt: a menu is
     * waiting on the answer and offers its own retry.
     *
     * @return list<array<string, mixed>>
     */
    public function launcher(string $sub): array
    {
        $response = $this->send(
            fn (): Response => $this->http()
                ->timeout(5)
                ->connectTimeout(5)
                ->withBasicAuth($this->clientId(), $this->clientSecret())
                ->acceptJson()
                ->asForm()
                ->post($this->url('launcher_path', '/oauth/launcher'), ['sub' => $sub]),
            maxAttempts: 1,
        );

        $this->assertOAuthResponse($response);

        $apps = $response->json('apps');

        if (! $response->successful() || ! is_array($apps) || ! array_is_list($apps)) {
            throw new RequestFailed("Reducates Account launcher request failed (HTTP {$response->status()}).");
        }

        return array_values(array_filter($apps, is_array(...)));
    }

    /**
     * @param  array<string, string>  $form
     */
    private function tokenRequest(array $form): Response
    {
        $response = $this->send(
            fn (): Response => $this->http()
                ->withBasicAuth($this->clientId(), $this->clientSecret())
                ->asForm()
                ->post($this->url('token_path'), $form)
        );

        $this->assertOAuthResponse($response);

        return $response;
    }

    // ------------------------------------------------------------------
    // Transport
    // ------------------------------------------------------------------

    /**
     * Retry connection errors and 5xx responses with jittered backoff.
     * Never retries 4xx (including invalid_grant) — those are deterministic.
     *
     * @param  Closure(): Response  $attempt
     * @param  int|null  $maxAttempts  Overrides `http.attempts`.
     */
    private function send(Closure $attempt, ?int $maxAttempts = null): Response
    {
        $maxAttempts = max(1, $maxAttempts ?? (int) config('reducates-account-sso.http.attempts', 3));
        $backoffMs = max(0, (int) config('reducates-account-sso.http.backoff_ms', 200));

        for ($attemptNumber = 1; ; $attemptNumber++) {
            try {
                $response = $attempt();
            } catch (ConnectionException $exception) {
                if ($attemptNumber >= $maxAttempts) {
                    throw new RequestFailed(
                        'Could not reach the Reducates Account server: '.$exception->getMessage(),
                        0,
                        $exception,
                    );
                }
                usleep(($backoffMs * $attemptNumber + random_int(0, 50)) * 1000);

                continue;
            }

            if ($response->status() === 429) {
                $retryAfter = $response->header('Retry-After');

                throw new RateLimited(
                    'Reducates Account rate limited the request; back off before retrying.',
                    is_numeric($retryAfter) ? (int) $retryAfter : null,
                );
            }

            if (! $response->serverError()) {
                return $response;
            }

            if ($attemptNumber >= $maxAttempts) {
                throw new RequestFailed("Reducates Account server error (HTTP {$response->status()}).");
            }

            usleep(($backoffMs * $attemptNumber + random_int(0, 50)) * 1000);
        }
    }

    private function http(): PendingRequest
    {
        return $this->factory
            ->timeout((int) config('reducates-account-sso.http.timeout', 10))
            ->connectTimeout((int) config('reducates-account-sso.http.connect_timeout', 10));
    }

    private function baseUrl(): string
    {
        $base = rtrim((string) config('reducates-account-sso.server.base_url'), '/');

        if ($base === '') {
            throw new ConfigurationInvalid('reducates-account-sso.server.base_url is not configured.');
        }

        $scheme = (string) (parse_url($base, PHP_URL_SCHEME) ?: 'https');
        $allowInsecure = config('app.env') === 'local'
            && config('reducates-account-sso.server.allow_insecure') === true;

        if ($scheme !== 'https' && ! $allowInsecure) {
            throw new ConfigurationInvalid(
                "reducates-account-sso.server.base_url must use HTTPS (got `{$scheme}://`). Plain HTTP is only allowed in local development with server.allow_insecure enabled.",
            );
        }

        return $base;
    }

    private function url(string $pathConfigKey, string $default = ''): string
    {
        return $this->baseUrl().'/'.ltrim((string) config("reducates-account-sso.server.{$pathConfigKey}", $default), '/');
    }

    /**
     * Map RFC 6749 error bodies on /oauth/* to typed exceptions.
     */
    private function assertOAuthResponse(Response $response): void
    {
        if (! in_array($response->status(), [400, 401], true)) {
            return;
        }

        $error = (string) ($response->json('error') ?? 'invalid_request');
        $description = (string) ($response->json('error_description') ?? 'The token endpoint rejected the request.');

        if ($error === 'invalid_grant') {
            throw new InvalidGrant($description);
        }

        throw new TokenExchangeFailed($error, $description);
    }

    private function clientId(): string
    {
        $id = (string) config('reducates-account-sso.client.id');

        if ($id === '') {
            throw new ConfigurationInvalid('reducates-account-sso.client.id is not configured.');
        }

        return $id;
    }

    private function clientSecret(): string
    {
        $secret = (string) config('reducates-account-sso.client.secret');

        if ($secret === '') {
            throw new ConfigurationInvalid('reducates-account-sso.client.secret is not configured.');
        }

        return $secret;
    }
}
