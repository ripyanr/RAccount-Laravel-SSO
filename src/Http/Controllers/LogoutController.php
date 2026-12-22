<?php

namespace Raccount\Sso\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Raccount\Sso\Client\RaccountClient;
use Raccount\Sso\Models\RaccountAccount;
use Raccount\Sso\Tokens\TokenService;
use Symfony\Component\HttpFoundation\Cookie;

final class LogoutController
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly RaccountClient $client,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            $account = RaccountAccount::query()->forUser($user)->first();

            if ($account !== null) {
                $this->tokens->revokeAll($account);
            }
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $checkedName = (string) config('raccount-sso.silent.checked_cookie', 'raccount_sso_checked');
        $cooldownSeconds = max(1, (int) config('raccount-sso.silent.cooldown_seconds', 300));

        $checkedCookie = new Cookie(
            $checkedName,
            '0',
            time() + $cooldownSeconds,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_LAX,
        );

        if ((bool) config('raccount-sso.logout.global', true)) {
            $postLogout = config('raccount-sso.logout.post_logout_redirect_uri');
            $postLogout = is_string($postLogout) && $postLogout !== '' ? $postLogout : null;

            return redirect()->away($this->client->logoutUrl($postLogout))->withCookie($checkedCookie);
        }

        return redirect()->to((string) config('raccount-sso.redirects.after_logout', '/'))->withCookie($checkedCookie);
    }
}
