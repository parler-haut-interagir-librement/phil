<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

/**
 * One line of the dry run, in the order of the file: what the import will do with it, for a refused row why, and for an
 * update the fields it changes.
 */
final readonly class PreviewLine
{
    /**
     * @param list<CellError>        $errors  empty unless the row is refused
     * @param list<FieldChange>|null $changes as `PlannedRow::$changes`
     */
    public function __construct(
        public int $line,
        public RowAction $action,
        public array $errors = [],
        public ?array $changes = null,
    ) {
    }
}
