<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

/**
 * A header of the file that the mapping replayed does not name: a column the supplier added, or every header of a
 * first file. It carries the column the planner guessed for it, or null when it is ignored, and the first distinct
 * values of its cells, so that the person checks the guess or what is left out before the import.
 */
final readonly class NewColumn
{
    public const int SAMPLES = 3;

    /**
     * @param list<string> $samples at most `SAMPLES` distinct cells that are not blank, trimmed, in the order of the file
     */
    public function __construct(
        public string $header,
        public int $position,
        public ?string $column,
        public array $samples,
    ) {
    }
}
