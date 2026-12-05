<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

/**
 * What one tester said of a staged key.
 */
final readonly class TestResult
{
    private function __construct(
        public string $tester,
        public bool $passed,
        public ?string $reason,
    ) {
    }

    public static function passed(string $tester): self
    {
        return new self($tester, true, null);
    }

    /**
     * A refusal, with a reason that names no material.
     */
    public static function failed(string $tester, string $reason): self
    {
        return new self($tester, false, $reason);
    }
}
