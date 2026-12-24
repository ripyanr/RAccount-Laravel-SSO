<?php

namespace ReducatesAccount\Sso\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ReducatesAccount\Sso\Contracts\LauncherAccess;
use ReducatesAccount\Sso\Exceptions\ConfigurationInvalid;
use ReducatesAccount\Sso\Launcher\AccessProbeVerifier;
use ReducatesAccount\Sso\Models\LinkedAccount;

/**
 * Answers Reducates Account when it asks whether a user can open this
 * application. The request carries no session; the signature authenticates it.
 */
final class LauncherAccessController
{
    public function __invoke(Request $request): JsonResponse
    {
        $verifier = new AccessProbeVerifier(
            (string) config('reducates-account-sso.client.id'),
            (string) config('reducates-account-sso.client.secret'),
        );

        $sub = $request->json('sub');

        if (! $verifier->verify($sub, $request->json('ts'), $request->json('sig'))) {
            return $this->respond(['error' => 'invalid_signature'], 401);
        }

        $path = $this->pathFor($sub);

        return $this->respond(['access' => $path !== null, 'path' => $path]);
    }

    private function pathFor(string $sub): ?string
    {
        $class = (string) config('reducates-account-sso.launcher.access');

        if ($class === '') {
            return null;
        }

        $account = LinkedAccount::query()->where('reducates_account_sub', $sub)->first();
        $user = null;

        if ($account !== null) {
            $user = $account->user;

            // A link whose user is gone means the user was deleted here.
            if (! $account->isActive() || ! $user instanceof Authenticatable) {
                return null;
            }
        }

        $access = app($class);

        if (! $access instanceof LauncherAccess) {
            throw new ConfigurationInvalid('reducates-account-sso.launcher.access must implement '.LauncherAccess::class.'.');
        }

        $path = $access->pathFor($user, $sub);

        return $path !== null && $this->isLocalPath($path) ? $path : null;
    }

    /**
     * A single leading slash, no backslash and no control characters, so the
     * value cannot send the browser to another origin.
     */
    private function isLocalPath(string $path): bool
    {
        return preg_match('#\A/(?!/)[^\\\\\p{Cc}]*\z#u', $path) === 1;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function respond(array $body, int $status = 200): JsonResponse
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store']);
    }
}
