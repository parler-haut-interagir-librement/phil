<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Fixtures;

use Phil\SecretsRotation\Contract\KeyTesterInterface;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\TestResult;

/**
 * A tester that passes, or refuses with the reason the test gives it.
 */
final class ScriptedTester implements KeyTesterInterface
{
    public function __construct(
        public ?string $refusal = null,
    ) {
    }

    public function test(KeyRing $ring, Key $candidate): TestResult
    {
        return null === $this->refusal ? TestResult::passed('scripted') : TestResult::failed('scripted', $this->refusal);
    }
}
