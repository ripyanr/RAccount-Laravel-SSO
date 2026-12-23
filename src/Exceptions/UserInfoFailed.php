<?php

namespace ReducatesAccount\Sso\Exceptions;

final class UserInfoFailed extends ReducatesAccountException
{
    public function __construct(
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }
}
