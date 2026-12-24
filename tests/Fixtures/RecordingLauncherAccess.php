<?php

namespace ReducatesAccount\Sso\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use ReducatesAccount\Sso\Contracts\LauncherAccess;

final class RecordingLauncherAccess implements LauncherAccess
{
    /**
     * @var list<array{user: Authenticatable|null, sub: string}>
     */
    public array $calls = [];

    public function __construct(private readonly ?string $path = '/workspace') {}

    public function pathFor(?Authenticatable $user, string $sub): ?string
    {
        $this->calls[] = ['user' => $user, 'sub' => $sub];

        return $this->path;
    }
}
