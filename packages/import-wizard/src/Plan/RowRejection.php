<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

use Phil\ImportWizard\Source\RowOrigin;

/**
 * A row refused: its physical line, its cells as written, why, cell by cell, and, from a combined source, where it comes
 * from.
 */
final readonly class RowRejection
{
    /**
     * @param list<string>              $cells
     * @param non-empty-list<CellError> $errors
     */
    public function __construct(
        public int $line,
        public array $cells,
        public array $errors,
        public ?RowOrigin $origin = null,
    ) {
    }
}
