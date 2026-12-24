<?php

namespace ReducatesAccount\Sso\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface LauncherAccess
{
    /**
     * Decide whether this application is listed in the app launcher for a
     * Reducates Account identity, and which page the entry opens.
     *
     * Called from a server-to-server request: there is no session and no
     * authenticated user, so decide from the arguments alone. A linked identity
     * that is not active is denied before this method runs.
     *
     * @param  Authenticatable|null  $user  The linked local user, or null when this identity has not signed in yet.
     * @param  string  $sub  The Reducates Account subject.
     * @return string|null A path starting with a single `/`, or null for no access.
     */
    public function pathFor(?Authenticatable $user, string $sub): ?string;
}
