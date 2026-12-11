<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

use Phil\ImportWizard\Profile\ColumnType;
use Phil\ImportWizard\Profile\Total;
use Phil\ImportWizard\Source\SourceRow;

/**
 * Internal: the total rows of one dry run — the first declares the total, the others are refused — and the sum they
 * are checked against.
 */
final class TotalRows
{
    private ?int $line = null;

    private ?int $declared = null;

    /** the position of the summed column among the headers, null when the file lacks it */
    private readonly ?int $position;

    /**
     * @param array<int, string> $resolved the column of each header, by position
     */
    public function __construct(
        private readonly Total $total,
        array $resolved,
    ) {
        $position = array_search($total->column, $resolved, true);
        $this->position = false === $position ? null : $position;
    }

    public function isTotal(SourceRow $row): bool
    {
        return $this->total->isTotalRow($row->cells);
    }

    /**
     * Keeps the whole number of the first total row; the error of a total row after it.
     */
    public function keep(SourceRow $row): ?CellError
    {
        if (null !== $this->line) {
            return new CellError(null, Reason::SecondTotal, null, $this->line);
        }

        $this->line = $row->line;
        $declared = null === $this->position ? null : ColumnType::Integer->parse(trim($row->cells[$this->position] ?? ''));
        $this->declared = \is_int($declared) ? $declared : null;

        return null;
    }

    /**
     * @param list<PlannedRow> $rows the rows written
     */
    public function check(array $rows): TotalCheck
    {
        $computed = 0;

        foreach ($rows as $row) {
            $value = $row->value($this->total->column);
            $computed += \is_int($value) ? $value : 0;
        }

        return new TotalCheck($this->total->column, $computed, $this->declared, $this->line);
    }
}
