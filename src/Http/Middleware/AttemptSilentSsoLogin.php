<?php

namespace Raccount\Sso\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AttemptSilentSsoLogin
{
    private const BOT_PATTERN = '/(bot|crawl|spider|slurp|mediapartners|facebookexternalhit|twitterbot|linkedinbot|whatsapp|telegrambot|slackbot|discordbot|curl|wget|python-requests|go-http-client|headlesschrome|lighthouse)/i';

    private const STATIC_EXTENSION_PATTERN = '/\.(css|js|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|json|xml|txt|pdf|zip)$/i';

    /**
     * @var list<string>
     */
    private const DEFAULT_EXCLUDED_PATHS = [
        'raccount',
        'raccount/*',
        'reducates-account',
        'reducates-account/*',
        'login',
        'register',
        'logout',
        'forgot-password',
        'reset-password*',
        'admin/login',
        'workspace/login',
        'api/*',
        'webhooks/*',
        'internal/*',
        'livewire/*',
        'up',
        'health',
        'sanctum/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (config('raccount-sso.silent.enabled', true) !== true
            || blank(config('raccount-sso.server.base_url'))
            || blank(config('raccount-sso.client.id'))
            || ! Route::has('raccount.silent')) {
            return $next($request);
        }

        if ($request->user() !== null || ! $request->isMethod('GET')) {
            return $next($request);
        }

        if ($request->expectsJson()
            || $request->ajax()
            || $request->hasHeader('X-Livewire')
            || $request->hasHeader('X-Inertia')) {
            return $next($request);
        }

        if ($request->hasHeader('Sec-Fetch-Mode')
            && strtolower((string) $request->header('Sec-Fetch-Mode')) !== 'navigate') {
            return $next($request);
        }

        $accept = $request->header('Accept');

        if (is_string($accept) && $accept !== '' && stripos($accept, 'text/html') === false) {
            return $next($request);
        }

        $userAgent = (string) $request->userAgent();

        if ($userAgent !== '' && preg_match(self::BOT_PATTERN, $userAgent) === 1) {
            return $next($request);
        }

        if (preg_match(self::STATIC_EXTENSION_PATTERN, $request->path()) === 1) {
            return $next($request);
        }

        if ($this->isExcludedRoute($request)) {
            return $next($request);
        }

        $checkedCookieName = (string) config('raccount-sso.silent.checked_cookie', 'raccount_sso_checked');
        $hintCookieName = (string) config('raccount-sso.silent.hint_cookie', 'raccount_sso_epoch');

        $checked = $request->cookie($checkedCookieName);
        $checked = is_string($checked) ? $checked : null;

        $hint = $request->cookie($hintCookieName);
        $hint = is_string($hint) ? $hint : null;

        if ($hint !== null && $hint !== '' && $hint !== $checked) {
            return redirect()->route('raccount.silent', ['next' => $request->getRequestUri()]);
        }

        if ($checked === null || $checked === '') {
            return redirect()->route('raccount.silent', ['next' => $request->getRequestUri()]);
        }

        return $next($request);
    }

    private function isExcludedRoute(Request $request): bool
    {
        $routeName = $request->route()?->getName();

        if (is_string($routeName) && Str::is(['raccount.*', 'reducates-account.*'], $routeName)) {
            return true;
        }

        $patterns = self::DEFAULT_EXCLUDED_PATHS;
        $prefix = trim((string) config('raccount-sso.routes.prefix', 'raccount'), '/');

        if ($prefix !== '') {
            $patterns[] = $prefix;
            $patterns[] = $prefix.'/*';
        }

        foreach ((array) config('raccount-sso.silent.except', []) as $pattern) {
            if (is_string($pattern) && $pattern !== '') {
                $patterns[] = ltrim($pattern, '/');
            }
        }

        return $request->is(...array_values(array_unique($patterns)));
    }
}
