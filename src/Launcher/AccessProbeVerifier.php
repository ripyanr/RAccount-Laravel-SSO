<?php

namespace ReducatesAccount\Sso\Launcher;

/**
 * Verifies the launcher access probe Reducates Account signs with this client's
 * secret.
 */
final class AccessProbeVerifier
{
    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly int $tolerance = 300,
    ) {}

    /**
     * The arguments are the raw values of the request body.
     *
     * @phpstan-assert-if-true non-empty-string $sub
     */
    public function verify(mixed $sub, mixed $timestamp, mixed $signature): bool
    {
        // An empty secret would let anyone compute a valid signature.
        if ($this->clientId === '' || $this->clientSecret === '') {
            return false;
        }

        if (! is_string($sub) || $sub === '' || ! is_string($signature)) {
            return false;
        }

        if (! is_int($timestamp) && ! (is_string($timestamp) && ctype_digit($timestamp))) {
            return false;
        }

        $expected = hash_hmac('sha256', "launcher-access\n{$this->clientId}\n{$sub}\n{$timestamp}", $this->clientSecret);

        return hash_equals($expected, $signature)
            && abs(now()->getTimestamp() - (int) $timestamp) <= $this->tolerance;
    }
}
