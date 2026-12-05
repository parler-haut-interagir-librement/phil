<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Contract;

use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\TestResult;

/**
 * A check of the application before a staged key signs: a link signed under the candidate is accepted, a provider
 * answers with it, a message signed under it is consumed. A tester that refuses holds the promotion back.
 */
interface KeyTesterInterface
{
    public function test(KeyRing $ring, Key $candidate): TestResult;
}
