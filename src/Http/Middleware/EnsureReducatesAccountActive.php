<?php

namespace ReducatesAccount\Sso\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use ReducatesAccount\Sso\Models\LinkedAccount;
use Symfony\Component\HttpFoundation\Response;

class EnsureReducatesAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || config('reducates-account-sso.middleware.enforce_status') !== true) {
            return $next($request);
        }

        // Enforcement is scoped to users who actually have a linked Reducates Account
        // identity: mixed-mode applications keep purely local users working.
        $account = LinkedAccount::query()
            ->forUser($user)
            ->first();

        if ($account === null || $account->status === LinkedAccount::STATUS_ACTIVE) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash(
            'reducates-account-sso.error',
            'Your Reducates Account identity is suspended or deleted on this application.',
        );

        return new RedirectResponse(
            route((string) config('reducates-account-sso.redirects.on_error', 'reducates-account.error')),
        );
    }
}
