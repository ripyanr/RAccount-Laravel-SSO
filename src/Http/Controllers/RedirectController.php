<?php

namespace Raccount\Sso\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Raccount\Sso\Client\RaccountClient;
use Raccount\Sso\Flow\Pkce;

final class RedirectController
{
    public function __construct(
        private readonly RaccountClient $client,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        return $this->login($request);
    }

    public function login(Request $request): RedirectResponse
    {
        $configuredPrompt = config('raccount-sso.prompt');
        $prompt = is_string($configuredPrompt) && $configuredPrompt !== '' ? $configuredPrompt : null;

        return $this->beginAuthorization($request, $prompt);
    }

    public function register(Request $request): RedirectResponse
    {
        return $this->beginAuthorization($request, 'create');
    }

    public function silent(Request $request): RedirectResponse
    {
        return $this->beginAuthorization($request, 'none', ['response_mode' => 'query'], true);
    }

    /**
     * @param  array<string, scalar|null>  $extraParams
     */
    private function beginAuthorization(
        Request $request,
        ?string $prompt = null,
        array $extraParams = [],
        bool $silent = false,
    ): RedirectResponse {
        $state = bin2hex(random_bytes(32));
        $verifier = Pkce::verifier();

        $request->session()->put('raccount-sso.state', $state);
        $request->session()->put('raccount-sso.verifier', $verifier);

        if ($silent) {
            $request->session()->put('raccount-sso.silent', true);
        } else {
            $request->session()->forget('raccount-sso.silent');
        }

        $returnTo = $this->sanitizeReturnTo(
            $request,
            $request->query('next') ?? $request->query('return_to'),
        );

        if ($returnTo !== null) {
            $request->session()->put('raccount-sso.return_to', $returnTo);
        } else {
            $request->session()->forget('raccount-sso.return_to');
        }

        return redirect()->away(
            $this->client->authorizationUrl($state, Pkce::challenge($verifier), $prompt, $extraParams),
        );
    }

    private function sanitizeReturnTo(Request $request, mixed $candidate): ?string
    {
        if (! is_string($candidate) || $candidate === '') {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1 || str_contains($candidate, '\\')) {
            return null;
        }

        if (str_starts_with($candidate, '/')) {
            if (str_starts_with($candidate, '//')) {
                return null;
            }

            return $candidate;
        }

        $parts = parse_url($candidate);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        $port = $parts['port'] ?? null;

        if (! in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])) {
            return null;
        }

        $isDefaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);
        $origin = $scheme.'://'.$host.($port !== null && ! $isDefaultPort ? ':'.$port : '');

        if (! hash_equals(strtolower($request->getSchemeAndHttpHost()), $origin)) {
            return null;
        }

        return $candidate;
    }
}
