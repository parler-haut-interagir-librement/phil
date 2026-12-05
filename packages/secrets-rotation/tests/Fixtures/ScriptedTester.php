<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Fixtures;

use Phil\SecretsRotation\Contract\KeyTesterInterface;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\TestResult;

/**
 * A tester that passes or refuses as the test sets it, and remembers what it was asked.
 */
final class ScriptedTester implements KeyTesterInterface
{
    /** @var list<int> */
    public array $tested = [];

    public function __construct(
        public ?string $refusal = null,
        private readonly string $name = 'scripted',
    ) {
    }

    public function test(KeyRing $ring, Key $candidate): TestResult
    {
        $this->tested[] = $candidate->version;

        return null === $this->refusal ? TestResult::passed($this->name) : TestResult::failed($this->name, $this->refusal);
    }
}
