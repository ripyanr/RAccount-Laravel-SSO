<?php

namespace Raccount\Sso\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Raccount\Sso\Client\RaccountClient;
use Raccount\Sso\Exceptions\ConfigurationInvalid;

final class ErrorController
{
    public function __construct(
        private readonly RaccountClient $client,
    ) {}

    public function __invoke(Request $request): View
    {
        $accountUrl = null;

        try {
            $accountUrl = $this->client->accountUrl();
        } catch (ConfigurationInvalid) {
            $accountUrl = null;
        }

        $error = $request->session()->get('raccount-sso.error');

        /** @var view-string $view */
        $view = 'raccount::error';

        return view($view, [
            'message' => is_string($error) && $error !== '' ? $error : null,
            'providerName' => (string) config('raccount-sso.provider_name', 'Reducates Account'),
            'retryUrl' => route('raccount.login'),
            'accountUrl' => $accountUrl,
        ]);
    }
}
