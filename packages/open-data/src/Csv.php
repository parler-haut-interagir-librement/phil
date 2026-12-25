<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * Writes a table as CSV (RFC 4180): UTF-8 without a byte order mark, a header line of the field names, CRLF line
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
                $line[] = self::quoted(FieldType::String === $field->type ? self::neutralised($cells[$index]) : $cells[$index]);
            }

            $lines[] = implode(',', $line);
        }

        return implode("\r\n", $lines)."\r\n";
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
