<?php

namespace ReducatesAccount\Sso\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use ReducatesAccount\Sso\Exceptions\ConfigurationInvalid;
use ReducatesAccount\Sso\Facades\ReducatesAccount;
use Symfony\Component\HttpFoundation\Response;

class RedirectAuthRoutesToSso
{
    private const PASSWORD_ROUTES = [
        'password.request',
        'password.reset',
        'password.email',
        'password.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $takenOver = (array) config('reducates-account-sso.exclusive.routes', []);

        if ($takenOver === [] || $request->user() !== null || $request->route() === null) {
            return $next($request);
        }

        $routeName = $request->route()->getName();

        if (! in_array($routeName, $takenOver, true)) {
            return $next($request);
        }

        $nextParam = $request->query('next');
        $params = is_string($nextParam) && $nextParam !== '' ? ['next' => $nextParam] : [];

        if ($routeName === 'register') {
            return redirect()->route('reducates-account.register', $params);
        }

        if (in_array($routeName, self::PASSWORD_ROUTES, true)) {
            try {
                return redirect()->away(ReducatesAccount::forgotPasswordUrl());
            } catch (ConfigurationInvalid $exception) {
                $request->session()->flash('reducates-account-sso.error', $exception->getMessage());

                return redirect()->route((string) config('reducates-account-sso.redirects.on_error', 'reducates-account.error'));
            }
        }

        return redirect()->route('reducates-account.login', $params);
    }
}
