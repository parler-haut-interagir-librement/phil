<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Contract;

/**
 * Told when a signature was accepted under a previous key: what still arrives signed under the old key during a
 * rotation, before the key is retired.
 */
interface VerificationObserverInterface
{
    public function verifiedUnderPrevious(string $secret, int $version): void;
}
