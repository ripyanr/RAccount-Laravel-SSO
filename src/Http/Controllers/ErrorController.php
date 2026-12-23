<?php

namespace ReducatesAccount\Sso\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use ReducatesAccount\Sso\Client\ReducatesAccountClient;
use ReducatesAccount\Sso\Exceptions\ConfigurationInvalid;

final class ErrorController
{
    public function __construct(
        private readonly ReducatesAccountClient $client,
    ) {}

    public function __invoke(Request $request): View
    {
        $accountUrl = null;

        try {
            $accountUrl = $this->client->accountUrl();
        } catch (ConfigurationInvalid) {
            $accountUrl = null;
        }

        $error = $request->session()->get('reducates-account-sso.error');

        /** @var view-string $view */
        $view = 'reducates-account::error';

        return view($view, [
            'message' => is_string($error) && $error !== '' ? $error : null,
            'providerName' => (string) config('reducates-account-sso.provider_name', 'Reducates Account'),
            'retryUrl' => route('reducates-account.login'),
            'accountUrl' => $accountUrl,
        ]);
    }
}
