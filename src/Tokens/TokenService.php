<?php

namespace ReducatesAccount\Sso\Tokens;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use ReducatesAccount\Sso\Client\Dto\TokenPair;
use ReducatesAccount\Sso\Client\Dto\UserInfo;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;
use ReducatesAccount\Sso\Exceptions\InvalidGrant;
use ReducatesAccount\Sso\Exceptions\ReducatesAccountException;
use ReducatesAccount\Sso\Models\LinkedAccount;

class TokenService
{
    public function __construct(
        private readonly ReducatesAccountClient $client,
    ) {}

    public function storeFor(Authenticatable $user, UserInfo $userinfo, TokenPair $tokens): LinkedAccount
    {
        return DB::transaction(function () use ($user, $userinfo, $tokens): LinkedAccount {
            /** @var LinkedAccount $account */
            $account = LinkedAccount::query()->updateOrCreate(
                ['reducates_account_sub' => $userinfo->sub],
                [
                    'user_type' => LinkedAccount::morphTypeFor($user),
                    'user_id' => $user->getAuthIdentifier(),
                    'email' => $userinfo->email,
                    'name' => $userinfo->name,
                    'picture_url' => $userinfo->picture,
                    'scopes' => $tokens->scopes,
                    'access_token' => $tokens->accessToken,
                    'refresh_token' => $tokens->refreshToken,
                    'access_expires_at' => $tokens->expiresAt(),
                    'status' => LinkedAccount::STATUS_ACTIVE,
                    'last_login_at' => now(),
                ],
            );

            return $account;
        });
    }

    /**
     * Rotate the refresh token. The server invalidates the old refresh token
     * on every use; an invalid_grant means the family was revoked — the
     * caller MUST log the user out and start a new authorization flow.
     *
     * @throws InvalidGrant
     */
    public function refresh(LinkedAccount $account): TokenPair
    {
        if ($account->refresh_token === null) {
            throw new InvalidGrant('No refresh token is stored for this account.');
        }

        try {
            $tokens = $this->client->refresh($account->refresh_token);
        } catch (InvalidGrant $exception) {
            $this->clearTokens($account);

            throw $exception;
        }

        $account->forceFill([
            'access_token' => $tokens->accessToken,
            'refresh_token' => $tokens->refreshToken,
            'access_expires_at' => $tokens->expiresAt(),
        ])->save();

        return $tokens;
    }

    /**
     * Best-effort revocation of both tokens; local secrets are dropped
     * regardless of the server outcome.
     */
    public function revokeAll(LinkedAccount $account): void
    {
        try {
            if ($account->refresh_token !== null) {
                $this->client->revoke($account->refresh_token, 'refresh_token');
            }

            if ($account->access_token !== null) {
                $this->client->revoke($account->access_token, 'access_token');
            }
        } catch (ReducatesAccountException $exception) {
            Log::warning('reducates-account-sso: token revocation failed.', ['exception' => (string) $exception]);
        }

        $this->clearTokens($account);
    }

    private function clearTokens(LinkedAccount $account): void
    {
        $account->forceFill([
            'access_token' => null,
            'refresh_token' => null,
            'access_expires_at' => null,
        ])->save();
    }
}
