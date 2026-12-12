<?php

declare(strict_types=1);

namespace Phil\Spreadsheet;

use Phil\Spreadsheet\Exception\InvalidSpreadsheet;
use Phil\Spreadsheet\Xlsx\CellReference;

/**
 * A rectangle of cells, such as `A2:A4`: its rows from 1 and its columns from 0, as `Row` numbers them, both ends
 * included. It names a block of merged cells, or the cells a defined name refers to.
 */
final readonly class CellRange
{
    /** The most rows and columns a spreadsheet holds: those of XLSX, which ODS shares. */
    public const int ROWS = 1_048_576;

    public const int COLUMNS = 16_384;

    /**
     * @throws InvalidSpreadsheet when a row or a column is outside the sheet, or the last comes before the first
     */
    public function __construct(
        public int $firstRow,
        public int $firstColumn,
        public int $lastRow,
        public int $lastColumn,
    ) {
        if ($firstRow < 1 || $lastRow > self::ROWS || $firstColumn < 0 || $lastColumn >= self::COLUMNS || $lastRow < $firstRow || $lastColumn < $firstColumn) {
            throw InvalidSpreadsheet::because(\sprintf('A range runs from rows 1 to %d and columns 0 to %d, its last cell after its first.', self::ROWS, self::COLUMNS - 1));
        }
    }

    /**
     * The range a reference writes: `B6`, `A2:A4`, with or without the `$` of absolute references, letters of either
     * case; null when the text is no such reference or names a cell outside the sheet.
     */
    public static function fromReference(string $reference): ?self
    {
        if (1 !== preg_match('/^\$?([A-Za-z]{1,3})\$?([1-9]\d{0,6})(?::\$?([A-Za-z]{1,3})\$?([1-9]\d{0,6}))?$/D', $reference, $match, \PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        // A single cell is a range whose last corner is its first.
        $firstColumn = (int) CellReference::column($match[1]) - 1;
        $lastColumn = (int) CellReference::column($match[3] ?? $match[1]) - 1;
        $firstRow = (int) $match[2];
        $lastRow = (int) ($match[4] ?? $match[2]);

        if (max($firstRow, $lastRow) > self::ROWS || max($firstColumn, $lastColumn) >= self::COLUMNS) {
            return null;
        }

        // A spreadsheet accepts the corners in any order: `A4:A2` is `A2:A4`.
        return new self(min($firstRow, $lastRow), min($firstColumn, $lastColumn), max($firstRow, $lastRow), max($firstColumn, $lastColumn));
    }

    /**
     * The range as a spreadsheet writes it: `A2:A4`, or `B6` for a single cell.
     */
    public function reference(): string
    {
        $first = CellReference::letters($this->firstColumn + 1).$this->firstRow;

        return $this->isSingleCell() ? $first : $first.':'.CellReference::letters($this->lastColumn + 1).$this->lastRow;
    }

    public function isSingleCell(): bool
    {
        return $this->firstRow === $this->lastRow && $this->firstColumn === $this->lastColumn;
    }

    /**
     * Whether the cell at that row, from 1, and that column, from 0, lies in the range.
     */
    public function contains(int $row, int $column): bool
    {
        return $row >= $this->firstRow && $row <= $this->lastRow && $column >= $this->firstColumn && $column <= $this->lastColumn;
    }

    public function overlaps(self $other): bool
    {
        return $this->firstRow <= $other->lastRow && $other->firstRow <= $this->lastRow
            && $this->firstColumn <= $other->lastColumn && $other->firstColumn <= $this->lastColumn;
    }
}
