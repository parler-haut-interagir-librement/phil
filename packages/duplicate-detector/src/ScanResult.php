<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

/**
 * What a scan found: the pairs to propose, the highest score first, and what it did not look at — the blocks too large
 * to compare, the sensitive fields its blocking keys could not read, and whether the bound on pairs stopped it.
 */
final readonly class ScanResult
{
    /**
     * @param list<Comparison>   $comparisons the duplicates and the pairs to review, the highest score first
     * @param array<string, int> $oversized   the blocks left out, by key, with their number of records
     * @param list<string>       $withheld    the sensitive fields a FieldValue or a FieldPrefix names and the caller may
     *                                        not read: the scan ran without those keys
     */
    public function __construct(
        public array $comparisons,
        public int $compared,
        public array $oversized = [],
        public bool $truncated = false,
        public array $withheld = [],
    ) {
    }

    /**
     * Whether every pair the blocking keys asked for was compared.
     */
    public function isComplete(): bool
    {
        return !$this->truncated && [] === $this->oversized && [] === $this->withheld;
    }

    /**
     * @return list<Comparison>
     */
    public function duplicates(): array
    {
        return array_values(array_filter($this->comparisons, static fn (Comparison $comparison): bool => Verdict::Duplicate === $comparison->verdict));
    }

    /**
     * @return list<Comparison>
     */
    public function toReview(): array
    {
        return array_values(array_filter($this->comparisons, static fn (Comparison $comparison): bool => Verdict::Review === $comparison->verdict));
    }
}
