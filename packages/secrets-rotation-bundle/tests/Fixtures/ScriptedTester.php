<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Fixtures;

use Phil\SecretsRotation\Contract\KeyTesterInterface;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\TestResult;
use Throwable;

/**
 * A tester that passes, refuses with the reason the test gives it, or throws as the client of a provider would.
 */
final class ScriptedTester implements KeyTesterInterface
{
    public function __construct(
        public ?string $refusal = null,
        public ?Throwable $failure = null,
    ) {
    }

    public function test(KeyRing $ring, Key $candidate): TestResult
    {
        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }

        return null === $this->refusal ? TestResult::passed('scripted') : TestResult::failed('scripted', $this->refusal);
    }
}
