<?php

namespace ReducatesAccount\Sso\Facades;

use Illuminate\Support\Facades\Facade;
use ReducatesAccount\Sso\Client\Dto\DirectoryPage;
use ReducatesAccount\Sso\Client\Dto\IntrospectionResult;
use ReducatesAccount\Sso\Client\Dto\TokenPair;
use ReducatesAccount\Sso\Client\Dto\UserInfo;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;

/**
 * @method static string authorizationUrl(string $state, string $codeChallenge, ?string $prompt = null, array<string, scalar|null> $extraParams = [])
 * @method static string logoutUrl(?string $postLogoutRedirectUri = null, ?int $timestamp = null)
 * @method static string accountUrl(string $path = '')
 * @method static string securityUrl()
 * @method static string dangerUrl()
 * @method static string forgotPasswordUrl()
 * @method static TokenPair exchangeCode(string $code, string $codeVerifier)
 * @method static TokenPair refresh(string $refreshToken)
 * @method static TokenPair clientCredentialsToken(string $scope)
 * @method static UserInfo userinfo(string $accessToken)
 * @method static IntrospectionResult introspect(string $token, string $hint = 'access_token')
 * @method static bool revoke(string $token, string $hint = 'refresh_token')
 * @method static DirectoryPage directoryPage(string $accessToken, ?string $cursor = null, ?\DateTimeInterface $updatedSince = null, ?int $limit = null)
 * @method static bool ping()
 * @method static list<array<string, mixed>> launcher(string $sub)
 *
 * @see ReducatesAccountClient
 */
final class ReducatesAccount extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'reducates-account-sso.client';
    }
}
