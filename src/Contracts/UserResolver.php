<?php

namespace ReducatesAccount\Sso\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use ReducatesAccount\Sso\Client\Dto\UserInfo;
use ReducatesAccount\Sso\Exceptions\AccountLinkageDenied;

interface UserResolver
{
    /**
     * Map a verified Reducates Account identity onto a local user.
     *
     * @throws AccountLinkageDenied
     */
    public function resolve(UserInfo $userinfo): Authenticatable;
}
