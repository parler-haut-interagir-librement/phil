<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

/**
 * What the testers of a secret said of its staged key.
 */
final readonly class TestReport
{
    /**
     * @param list<TestResult> $results
     */
    public function __construct(
        public string $secret,
        public int $version,
        public array $results,
    ) {
    }

    /**
     * Whether every tester passed; true with no tester.
     */
    public function passed(): bool
    {
        return [] === $this->failures();
    }

    /**
     * @return list<TestResult>
     */
    public function failures(): array
    {
        return array_values(array_filter($this->results, static fn (TestResult $result): bool => !$result->passed));
    }

    /**
     * The refusals as one line: each tester and its reason.
     */
    public function summary(): string
    {
        return implode('; ', array_map(static fn (TestResult $result): string => $result->tester.': '.$result->reason, $this->failures()));
    }
}
