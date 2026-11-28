<?php

declare(strict_types=1);

namespace Phil\Competencies\Import;

use Phil\Competencies\Framework;

/**
 * A framework read from a CASE package, and what was left aside: for each reason, how many members of the package it
 * set aside.
 */
final readonly class ImportResult
{
    /**
     * @param array<string, int> $skipped how many members each reason set aside
     */
    public function __construct(
        public Framework $framework,
        public array $skipped = [],
    ) {
    }

    public function skippedCount(): int
    {
        return array_sum($this->skipped);
    }
}
