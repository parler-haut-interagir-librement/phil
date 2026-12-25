<?php

declare(strict_types=1);

namespace Phil\DataTableExport\Csv;

/**
 * Keeps a spreadsheet from reading a cell of a CSV file as a formula. A text that starts with `=`, `+`, `-`, `@`, one of
 * these signs in full width, a tab, a carriage return or a line feed — or with one of them after spaces, which some
 * spreadsheets skip — gets a leading apostrophe, which the spreadsheet shows as text. A number written as text, `-12` or `+3.5`, stays as it is: no spreadsheet
 * runs it.
 */
final class FormulaGuard
{
    /** The full-width signs, last, are read as the ASCII ones by some spreadsheets. */
    private const array TRIGGERS = ['=', '+', '-', '@', "\t", "\r", "\n", "\u{FF1D}", "\u{FF0B}", "\u{FF0D}", "\u{FF20}"];

    private const string NUMBER = '/^[+-]?(\d+([.,]\d+)?|[.,]\d+)([eE][+-]?\d+)?$/D';

    public static function protect(string $text): string
    {
        $start = ltrim($text, ' ');

        if (!array_any(self::TRIGGERS, static fn (string $trigger): bool => str_starts_with($start, $trigger)) || 1 === preg_match(self::NUMBER, $text)) {
            return $text;
        }

        return "'".$text;
    }
}
