<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Csv;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use SplFileObject;
use Throwable;

/**
 * Reads a CSV file of codes as Imports takes them: a first row of column names, then one row per code, in UTF-8, a
 * byte order mark allowed. Blank rows are skipped; a row of another width than the first is refused.
 */
final class CsvRows
{
    private function __construct()
    {
    }

    /**
     * @param string $delimiter `,` or `;`, which spreadsheets in French write, or a tab
     *
     * @return array<int, array<string, string>> the cells by column, keyed by the row's number, the first being 1
     *
     * @throws InvalidCoupon when the file cannot be read, or is not such a table
     */
    public static function read(string $path, string $delimiter = ','): array
    {
        if (!\in_array($delimiter, [',', ';', "\t"], true)) {
            throw InvalidCoupon::because('The columns are separated by a comma, a semicolon or a tab.');
        }

        try {
            $file = new SplFileObject($path, 'r');
        } catch (Throwable) {
            throw InvalidCoupon::because(\sprintf('The file %s cannot be read.', $path));
        }

        // The byte order mark that spreadsheets put before a file in UTF-8.
        if ("\u{FEFF}" !== $file->fread(3)) {
            $file->rewind();
        }

        $header = null;
        $rows = [];
        $number = 0;

        while (!$file->eof()) {
            $cells = $file->fgetcsv($delimiter, '"', '');
            ++$number;

            if (!\is_array($cells)) {
                continue;
            }

            $cells = array_map(static fn (?string $cell): string => $cell ?? '', $cells);

            if ([''] === $cells) {
                continue;
            }

            if ([] !== array_filter($cells, static fn (string $cell): bool => !mb_check_encoding($cell, 'UTF-8'))) {
                throw InvalidCoupon::because(\sprintf('Row %d is not written in UTF-8.', $number));
            }

            if (null === $header) {
                $header = self::header($cells);

                continue;
            }

            if (\count($cells) !== \count($header)) {
                throw InvalidCoupon::because(\sprintf('Row %d holds %d cells, the first row %d.', $number, \count($cells), \count($header)));
            }

            $rows[$number] = array_combine($header, $cells);
        }

        return null === $header ? throw InvalidCoupon::because('The file holds no row.') : $rows;
    }

    /**
     * @param array<int, string> $cells
     *
     * @return array<int, string>
     */
    private static function header(array $cells): array
    {
        $names = array_map(static fn (string $name): string => strtolower(trim($name)), $cells);

        if (!\in_array('code', $names, true) || \count(array_unique($names)) !== \count($names)) {
            throw InvalidCoupon::because('The first row names the columns, each once, and one of them is "code".');
        }

        return $names;
    }
}
