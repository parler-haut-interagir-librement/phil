<?php

declare(strict_types=1);

namespace Phil\OpenData;

use SplTempFileObject;

/**
 * Writes a table as CSV (RFC 4180), and reads it back: UTF-8 without a byte order mark, a header line of the field names, CRLF line
 * endings, a cell quoted when it holds a comma, a quote or a line break.
 *
 * A text cell that starts with `=`, `+`, `-`, `@`, one of these signs in full width, a tab, a carriage return or a
 * line feed is prefixed with an apostrophe: a spreadsheet would run it as a formula (CSV injection). Numbers, dates and booleans are checked by their field: a
 * minus sign there starts a negative number, which stays as it is.
 */
final class Csv
{
    /**
     * @param list<Field>        $fields
     * @param list<list<string>> $rows   the cells of each row, as `Field::cell()` gave them
     */
    public static function write(array $fields, array $rows): string
    {
        $lines = [implode(',', array_map(static fn (Field $field): string => $field->name, $fields))];

        foreach ($rows as $cells) {
            $line = [];

            foreach ($fields as $index => $field) {
                $line[] = self::quoted(self::written($field, $cells[$index]));
            }

            $lines[] = implode(',', $line);
        }

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * The rows of a file `write()` wrote, its header line first, each cell as a reader sees it.
     *
     * @return list<list<string>>
     */
    public static function read(string $csv): array
    {
        $file = new SplTempFileObject();
        $file->fwrite($csv);
        $file->rewind();

        $rows = [];

        while (\is_array($row = $file->fgetcsv(escape: ''))) {
            // The empty line of a single empty cell reads as null.
            $rows[] = array_map(static fn (?string $cell): string => $cell ?? '', $row);
        }

        return $rows;
    }

    /**
     * A cell as the file gives it, once unquoted.
     */
    public static function written(Field $field, string $cell): string
    {
        return FieldType::String === $field->type ? self::neutralised($cell) : $cell;
    }

    public static function neutralised(string $cell): string
    {
        return 1 === preg_match('/\A(?:[=+\-@\t\r\n]|\xEF\xBC[\x9D\x8B\x8D\xA0])/', $cell) ? "'".$cell : $cell;
    }

    private static function quoted(string $cell): string
    {
        return 1 === preg_match('/[",\r\n]/', $cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell;
    }
}
