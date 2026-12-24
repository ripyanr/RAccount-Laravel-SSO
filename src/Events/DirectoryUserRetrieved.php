<?php

namespace ReducatesAccount\Sso\Events;

use ReducatesAccount\Sso\Client\Dto\DirectoryUser;

final class DirectoryUserRetrieved
{
    public function __construct(
        public readonly DirectoryUser $user,
    ) {}
}
