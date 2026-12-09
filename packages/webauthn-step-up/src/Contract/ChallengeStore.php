<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Contract;

/**
 * Where a challenge waits for its answer, under a key of the person and the action. A challenge is taken once: the
 * store forgets it as it gives it back, whether the answer then holds or not.
 */
interface ChallengeStore
{
    public function put(string $key, string $value): void;

    public function take(string $key): ?string;
}
