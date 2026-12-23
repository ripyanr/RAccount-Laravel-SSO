<?php

namespace ReducatesAccount\Sso\Exceptions;

class TokenExchangeFailed extends ReducatesAccountException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $errorDescription,
    ) {
        parent::__construct("Reducates Account token endpoint rejected the request: [{$errorCode}] {$errorDescription}");
    }
}
