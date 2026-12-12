<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Xlsx;

use Phil\Spreadsheet\CellType;

/**
 * Which number formats of an XLSX workbook show a date or a time: a serial number under one of them is read as a date,
 * a date and time or a time of day, under the others as a number. An elapsed time such as `[h]:mm` counts hours past a
 * day: it is a number of days, not a time of day.
 *
 * @internal
 */
final class NumberFormats
{
    /** The built-in formats of a day: 14 to 17, and those of the East Asian locales. */
    private const array BUILT_IN_DATES = [14, 15, 16, 17, 27, 28, 29, 30, 31, 34, 35, 36, 50, 51, 52, 53, 54, 57, 58];

    /**
     * The built-in formats of a time of day: 18 to 21, 45 and 47, and those of the East Asian locales; 46, `[h]:mm:ss`,
     * is an elapsed time.
     */
    private const array BUILT_IN_TIMES = [18, 19, 20, 21, 32, 33, 45, 47, 55, 56];

    /** The built-in format of a day and a time, `m/d/yy h:mm`. */
    private const int BUILT_IN_DATE_TIME = 22;

    /**
     * Date for a format of a day, DateTime for a day with a time of day, Time for a time of day alone, null for any
     * other.
     *
     * @param string|null $code the format's code, for a format the workbook declares
     */
    public static function kind(int $id, ?string $code): ?CellType
    {
        if (null === $code) {
            return match (true) {
                \in_array($id, self::BUILT_IN_DATES, true) => CellType::Date,
                \in_array($id, self::BUILT_IN_TIMES, true) => CellType::Time,
                self::BUILT_IN_DATE_TIME === $id => CellType::DateTime,
                default => null,
            };
        }

        // The texts in quotes, the escaped characters, the paddings and the fills are no date; only the format of the
        // positive numbers counts.
        $code = (string) preg_replace('/"[^"]*"|\\\\.|_.|\*./', '', $code);
        $code = strtolower(explode(';', $code, 2)[0]);

        if (1 === preg_match('/\[(?:h+|m+|s+)\]/', $code)) {
            return null;
        }

        // The colours, the conditions and the locales are no date either.
        $code = (string) preg_replace('/\[[^\]]*\]/', '', $code);
        $day = 1 === preg_match('/[dy]|mmm/', $code);
        $time = 1 === preg_match('/[hs]|am\/pm|a\/p/', $code);

        return match (true) {
            $time => $day ? CellType::DateTime : CellType::Time,
            $day, str_contains($code, 'm') => CellType::Date,
            default => null,
        };
    }
}
