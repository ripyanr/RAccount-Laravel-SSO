<?php

namespace Raccount\Sso\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Raccount\Sso\Exceptions\ConfigurationInvalid;
use Raccount\Sso\Facades\Raccount;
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
        $takenOver = (array) config('raccount-sso.exclusive.routes', []);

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
            return redirect()->route('raccount.register', $params);
        }

        if (in_array($routeName, self::PASSWORD_ROUTES, true)) {
            try {
                return redirect()->away(Raccount::forgotPasswordUrl());
            } catch (ConfigurationInvalid $exception) {
                $request->session()->flash('raccount-sso.error', $exception->getMessage());

                return redirect()->route((string) config('raccount-sso.redirects.on_error', 'raccount.error'));
            }
        }

        return redirect()->route('raccount.login', $params);
    }
}
