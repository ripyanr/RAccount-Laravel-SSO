<?php

namespace Raccount\Sso\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Raccount\Sso\Client\RaccountClient;
use Raccount\Sso\Exceptions\RaccountException;
use Raccount\Sso\Models\RaccountAccount;

/**
 * Same-origin source of the app launcher's list for the signed-in user.
 */
final class LauncherController
{
    public function __invoke(Request $request, RaccountClient $client): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->respond(['message' => 'Unauthenticated.'], 401);
        }

        $account = RaccountAccount::query()
            ->forUser($user)
            ->where('status', RaccountAccount::STATUS_ACTIVE)
            ->first();

        if ($account === null) {
            return $this->respond(['apps' => []]);
        }

        try {
            return $this->respond(['apps' => $client->launcher($account->raccount_sub)]);
        } catch (RaccountException $exception) {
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
