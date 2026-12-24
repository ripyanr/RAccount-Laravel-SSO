<?php

namespace ReducatesAccount\Sso\Exceptions;

final class RateLimited extends ReducatesAccountException
{
    public function __construct(
        string $message,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message);
    }
}
