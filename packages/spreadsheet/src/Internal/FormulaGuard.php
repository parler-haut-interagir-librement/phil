<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Internal;

/**
 * The texts a spreadsheet would run as a formula when the file is opened or pasted: those starting with `=`, `+`, `-`,
 * `@`, one of these signs in full width, a tab, a carriage return or a line feed (OWASP, CSV injection).
 *
 * @internal
 */
final class FormulaGuard
{
    /** The full-width signs, last, are read as the ASCII ones by some spreadsheets. */
    private const array STARTS = ['=', '+', '-', '@', "\t", "\r", "\n", "\u{FF1D}", "\u{FF0B}", "\u{FF0D}", "\u{FF20}"];

    public static function isRisky(string $text): bool
    {
        return array_any(self::STARTS, static fn (string $start): bool => str_starts_with($text, $start));
    }
}
