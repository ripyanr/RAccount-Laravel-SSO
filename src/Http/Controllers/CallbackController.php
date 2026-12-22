<?php

namespace Raccount\Sso\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Raccount\Sso\Client\RaccountClient;
use Raccount\Sso\Contracts\UserResolver;
use Raccount\Sso\Exceptions\AccountLinkageDenied;
use Raccount\Sso\Tokens\TokenService;
use Symfony\Component\HttpFoundation\Cookie;

final class CallbackController
{
    public function __construct(
        private readonly RaccountClient $client,
        private readonly TokenService $tokens,
    ) {}

    public function __invoke(Request $request, UserResolver $resolver): RedirectResponse
    {
        $isSilent = (bool) $request->session()->pull('raccount-sso.silent', false);
        $returnTo = $request->session()->pull('raccount-sso.return_to');
        $returnTo = is_string($returnTo) && $returnTo !== '' ? $returnTo : null;

        $checkedName = (string) config('raccount-sso.silent.checked_cookie', 'raccount_sso_checked');

        if ($isSilent && $request->query('error') === 'login_required') {
            $request->session()->forget(['raccount-sso.state', 'raccount-sso.verifier']);

            $hintName = (string) config('raccount-sso.silent.hint_cookie', 'raccount_sso_epoch');
            $hint = $request->cookie($hintName);
            $checkedValue = is_string($hint) && $hint !== '' ? $hint : '0';
            $cooldownSeconds = max(1, (int) config('raccount-sso.silent.cooldown_seconds', 300));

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
                'raccount-sso.error',
                (string) ($request->query('error_description') ?? $request->query('error')),
            );

            return redirect()->route((string) config('raccount-sso.redirects.on_error', 'raccount.error'));
        }

        $state = $request->session()->pull('raccount-sso.state');
        $verifier = $request->session()->pull('raccount-sso.verifier');

        if (! is_string($state) || ! is_string($verifier)
            || ! hash_equals($state, (string) $request->query('state', ''))) {
            abort(419, 'The SSO state parameter is invalid or has expired.');
        }

        $tokens = $this->client->exchangeCode((string) $request->query('code', ''), $verifier);
        $userinfo = $this->client->userinfo($tokens->accessToken);

        try {
            $user = $resolver->resolve($userinfo);
        } catch (AccountLinkageDenied $exception) {
            $request->session()->flash('raccount-sso.error', $exception->getMessage());

            return redirect()->route((string) config('raccount-sso.redirects.on_error', 'raccount.error'));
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
            : redirect()->intended((string) config('raccount-sso.redirects.after_login', '/home'));

        return $response->withCookie($forgetCookie);
    }
}
