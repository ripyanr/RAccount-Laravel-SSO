<?php

namespace ReducatesAccount\Sso\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;
use ReducatesAccount\Sso\Contracts\UserResolver;
use ReducatesAccount\Sso\Exceptions\AccountLinkageDenied;
use ReducatesAccount\Sso\Tokens\TokenService;
use Symfony\Component\HttpFoundation\Cookie;

final class CallbackController
{
    public function __construct(
        private readonly ReducatesAccountClient $client,
        private readonly TokenService $tokens,
    ) {}

    public function __invoke(Request $request, UserResolver $resolver): RedirectResponse
    {
        $isSilent = (bool) $request->session()->pull('reducates-account-sso.silent', false);
        $returnTo = $request->session()->pull('reducates-account-sso.return_to');
        $returnTo = is_string($returnTo) && $returnTo !== '' ? $returnTo : null;

        $checkedName = (string) config('reducates-account-sso.silent.checked_cookie', 'reducates_account_sso_checked');

        if ($isSilent && $request->query('error') === 'login_required') {
            $request->session()->forget(['reducates-account-sso.state', 'reducates-account-sso.verifier']);

            $hintName = (string) config('reducates-account-sso.silent.hint_cookie', 'reducates_account_sso_epoch');
            $hint = $request->cookie($hintName);
            $checkedValue = is_string($hint) && $hint !== '' ? $hint : '0';
            $cooldownSeconds = max(1, (int) config('reducates-account-sso.silent.cooldown_seconds', 300));

            $cookie = new Cookie(
                $checkedName,
                $checkedValue,
                time() + $cooldownSeconds,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                Cookie::SAMESITE_LAX,
            );

            return redirect()->to($returnTo ?? '/')->withCookie($cookie);
        }

        if ($request->filled('error')) {
            $request->session()->flash(
                'reducates-account-sso.error',
                (string) ($request->query('error_description') ?? $request->query('error')),
            );

            return redirect()->route((string) config('reducates-account-sso.redirects.on_error', 'reducates-account.error'));
        }

        $state = $request->session()->pull('reducates-account-sso.state');
        $verifier = $request->session()->pull('reducates-account-sso.verifier');

        if (! is_string($state) || ! is_string($verifier)
            || ! hash_equals($state, (string) $request->query('state', ''))) {
            abort(419, 'The SSO state parameter is invalid or has expired.');
        }

        $tokens = $this->client->exchangeCode((string) $request->query('code', ''), $verifier);
        $userinfo = $this->client->userinfo($tokens->accessToken);

        try {
            $user = $resolver->resolve($userinfo);
        } catch (AccountLinkageDenied $exception) {
            $request->session()->flash('reducates-account-sso.error', $exception->getMessage());

            return redirect()->route((string) config('reducates-account-sso.redirects.on_error', 'reducates-account.error'));
        }

        $this->tokens->storeFor($user, $userinfo, $tokens);

        Auth::login($user);
        $request->session()->regenerate();

        $forgetCookie = new Cookie(
            $checkedName,
            '',
            time() - 3600,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_LAX,
        );

        $response = $returnTo !== null
            ? redirect()->to($returnTo)
            : redirect()->intended((string) config('reducates-account-sso.redirects.after_login', '/home'));

        return $response->withCookie($forgetCookie);
    }
}
