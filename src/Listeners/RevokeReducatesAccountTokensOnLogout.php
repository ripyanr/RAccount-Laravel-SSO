<?php

namespace ReducatesAccount\Sso\Listeners;

use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Log;
use ReducatesAccount\Sso\Models\LinkedAccount;
use ReducatesAccount\Sso\Tokens\TokenService;
use Throwable;

/**
 * Revokes stored Reducates Account tokens whenever a user logs out through
 * any Laravel or Filament logout endpoint. Idempotent: LogoutController clears
 * tokens prior to Auth::logout(), so this listener performs no duplicate HTTP
 * revocation when tokens are already cleared.
 */
final class RevokeReducatesAccountTokensOnLogout
{
    public function __construct(
        private readonly TokenService $tokens,
    ) {}

    public function handle(Logout $event): void
    {
        if ($event->user === null) {
            return;
        }

        try {
            $account = LinkedAccount::query()->forUser($event->user)->first();
        } catch (Throwable $exception) {
            Log::warning('reducates-account-sso: could not load linked account during logout.', ['exception' => $exception->getMessage()]);

            return;
        }

        if ($account === null || ($account->refresh_token === null && $account->access_token === null)) {
            return;
        }

        $this->tokens->revokeAll($account);
    }
}
