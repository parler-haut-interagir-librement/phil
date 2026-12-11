<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

use Phil\ImportWizard\Source\RowOrigin;

/**
 * One line of the dry run, in the order of the file: what the import will do with it, for a refused row why, for an
 * update the fields it changes, the columns marked unknown, and where it comes from.
 */
final readonly class PreviewLine
{
    /**
     * @param list<CellError>        $errors  empty unless the row is refused
     * @param list<FieldChange>|null $changes as `PlannedRow::$changes`
     * @param list<string>           $unknown as `PlannedRow::$unknown`
     */
    public function __construct(
        public int $line,
        public RowAction $action,
        public array $errors = [],
        public ?array $changes = null,
        public array $unknown = [],
        public ?RowOrigin $origin = null,
    ) {
    }
}
