<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Csv;

/**
 * What a spreadsheet runs a cell as a formula for, when the cell starts with it: `CsvWriter` guards the cell with an
 * apostrophe, and `CsvReader` drops that apostrophe.
 *
 * @internal
 */
final class FormulaStart
{
    /** The full-width signs, last, are read as the ASCII ones by some spreadsheets. */
    private const array STARTS = ['=', '+', '-', '@', "\t", "\r", "\n", "\u{FF1D}", "\u{FF0B}", "\u{FF0D}", "\u{FF20}"];

    public static function in(string $cell): bool
    {
        return array_any(self::STARTS, static fn (string $start): bool => str_starts_with($cell, $start));
    }
}
