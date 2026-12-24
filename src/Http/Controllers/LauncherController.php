<?php

namespace ReducatesAccount\Sso\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;
use ReducatesAccount\Sso\Exceptions\ReducatesAccountException;
use ReducatesAccount\Sso\Models\LinkedAccount;

/**
 * Same-origin source of the app launcher's list for the signed-in user.
 */
final class LauncherController
{
    public function __invoke(Request $request, ReducatesAccountClient $client): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->respond(['message' => 'Unauthenticated.'], 401);
        }

        $account = LinkedAccount::query()
            ->forUser($user)
            ->where('status', LinkedAccount::STATUS_ACTIVE)
            ->first();

        if ($account === null) {
            return $this->respond(['apps' => []]);
        }

        try {
            return $this->respond(['apps' => $client->launcher($account->reducates_account_sub)]);
        } catch (ReducatesAccountException $exception) {
            report($exception);

            return $this->respond(['apps' => []], 502);
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function respond(array $body, int $status = 200): JsonResponse
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store']);
    }
}
