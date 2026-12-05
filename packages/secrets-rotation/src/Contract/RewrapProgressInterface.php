<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Contract;

/**
 * How many values the application still holds encrypted under a previous key, for RetirementPolicy::afterRewrap():
 * the key leaves its ring only at zero.
 */
interface RewrapProgressInterface
{
    public function remaining(string $secret, int $version): int;
}
