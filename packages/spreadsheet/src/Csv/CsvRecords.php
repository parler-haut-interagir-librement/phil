<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Csv;

use Phil\Spreadsheet\Exception\ReadRefused;
use Phil\Spreadsheet\ReadLimits;

/**
 * The records of a CSV file, parsed from chunks: the bytes of a record are spent and its fields counted as they are
 * read, so a record over `maxRowBytes` or `maxColumns` is refused before it fills memory, where `fgetcsv()` builds every
 * field of the record first. A record that is one line of the buffer, found within the limits, is split at once.
 *
 * It reads as `fgetcsv()` without an escape character does: a field that opens with the enclosure, after spaces or tabs
 * dropped, may hold the delimiter, line breaks and the enclosure doubled, and keeps the text after its closing
 * enclosure; a record ends at "\n" outside an enclosure, a "\r" before it dropped, and a field without an enclosure
 * loses one "\r" at its end.
 *
 * @internal
 */
final class CsvRecords
{
    private const int CHUNK_BYTES = 65_536;

    /** What `fgetcsv()` drops before an enclosure that opens a field. */
    private const string LEADING_SPACES = " \t\r\v\f";

    private string $buffer = '';

    private int $offset = 0;

    /** A line whose fields all close the enclosure they open: the record ends with it. */
    private readonly string $closedLine;

    /**
     * @param resource $file
     */
    public function __construct(
        private readonly mixed $file,
        private readonly CsvDialect $dialect,
        private readonly ReadLimits $limits,
    ) {
        $delimiter = preg_quote($dialect->delimiter, '/');
        $enclosure = preg_quote($dialect->enclosure, '/');
        $spaces = self::LEADING_SPACES;
        $field = \sprintf('[%1$s]*+%2$s(?:[^%2$s]++|%2$s%2$s)*+%2$s[^%3$s]*+|(?![%1$s]*+%2$s)[^%3$s]*+', $spaces, $enclosure, $delimiter);
        $this->closedLine = \sprintf('/^(?:%1$s)(?:%2$s(?:%1$s))*+$/D', $field, $delimiter);
    }

    /**
     * The fields of the next record.
     *
     * @param int $number the record's number, for the refusals
     *
     * @return list<string>|null an empty list for a blank line, null past the last record
     *
     * @throws ReadRefused when the record goes over the bytes of a row or the columns
     */
    public function next(int $number): ?array
    {
        if (!$this->more()) {
            return null;
        }

        $fields = $this->plainLine();

        if (null !== $fields) {
            return $fields;
        }

        $fields = [];
        $bytes = 0;

        do {
            [$field, $recordEnded, $blankLine] = $this->field($number, $bytes);

            if ($blankLine && [] === $fields) {
                return [];
            }

            if (\count($fields) === $this->limits->maxColumns) {
                throw ReadRefused::overLimit(\sprintf('The number of cells of the record %d', $number), $this->limits->maxColumns);
            }

            $fields[] = $field;
        } while (!$recordEnded);

        return $fields;
    }

    /**
     * The fields of a record that is one line of the buffer without an enclosure, within the limits, split at once: the
     * other records, and those over a limit, are read field by field.
     *
     * @return list<string>|null
     */
    private function plainLine(): ?array
    {
        $end = strpos($this->buffer, "\n", $this->offset);

        if (false === $end) {
            return null;
        }

        $line = substr($this->buffer, $this->offset, $end - $this->offset);
        $delimiters = substr_count($line, $this->dialect->delimiter);

        if ($delimiters >= $this->limits->maxColumns || \strlen($line) - $delimiters > $this->limits->maxRowBytes) {
            return null;
        }

        if (str_contains($line, $this->dialect->enclosure)) {
            return $this->closedLine($line, $end);
        }

        $this->offset = $end + 1;
        $line = $this->withoutCarriageReturn($line);

        if ('' === $line) {
            return [];
        }

        // The delimiter is one byte: its first byte is the delimiter, typed as the non-empty string explode() takes.
        $fields = explode($this->dialect->delimiter[0], $line);

        if (str_contains($line, "\r")) {
            $fields = array_map($this->withoutCarriageReturn(...), $fields);
        }

        return $fields;
    }

    /**
     * The fields of a line with enclosures, when each closes on the line: the line, within the limits, is then the whole
     * record, which `str_getcsv()` splits as `fgetcsv()` would.
     *
     * @return list<string>|null
     */
    private function closedLine(string $line, int $end): ?array
    {
        if (1 !== preg_match($this->closedLine, $line)) {
            return null;
        }

        $this->offset = $end + 1;

        /** @var list<string> */
        return str_getcsv($line, $this->dialect->delimiter, $this->dialect->enclosure, '');
    }

    /**
     * Reads one field, up to the delimiter, the end of the record or the end of the file.
     *
     * @return array{string, bool, bool} the field, whether the record ended, whether its line is blank
     */
    private function field(int $number, int &$bytes): array
    {
        $delimiter = $this->dialect->delimiter;
        // What was read inside the enclosure, then what was read outside it, where a "\r" may end the line.
        $enclosed = '';
        $outside = '';
        $quoted = false;
        // Until a byte other than a leading space is read, the enclosure still opens the field.
        $mayOpen = true;

        while ($this->more()) {
            $length = strcspn($this->buffer, $delimiter."\n".($mayOpen ? $this->dialect->enclosure : ''), $this->offset);
            $piece = substr($this->buffer, $this->offset, $length);
            $this->offset += $length;
            $this->spend($number, $bytes, $piece);
            $outside .= $piece;
            $mayOpen = $mayOpen && \strlen($piece) === strspn($piece, self::LEADING_SPACES);

            if ($this->offset === \strlen($this->buffer)) {
                continue;
            }

            $stop = $this->buffer[$this->offset++];

            if ($stop === $delimiter) {
                return [$quoted ? $enclosed.$outside : $this->withoutCarriageReturn($outside), false, false];
            }

            if ("\n" === $stop) {
                return $this->lastField($enclosed, $outside, $quoted);
            }

            if ($mayOpen) {
                // The enclosure, after nothing but leading spaces: they are dropped.
                $enclosed = $this->enclosed($number, $bytes);
                $outside = '';
                $quoted = true;
                $mayOpen = false;

                continue;
            }

            $this->spend($number, $bytes, $stop);
            $outside .= $stop;
        }

        return $this->lastField($enclosed, $outside, $quoted);
    }

    /**
     * Reads inside an enclosure, the enclosure doubled read as one, up to the closing enclosure or the end of the file.
     */
    private function enclosed(int $number, int &$bytes): string
    {
        $enclosure = $this->dialect->enclosure;
        $text = '';

        while ($this->more()) {
            $close = strpos($this->buffer, $enclosure, $this->offset);
            $piece = substr($this->buffer, $this->offset, false === $close ? null : $close - $this->offset);
            $this->spend($number, $bytes, $piece);
            $text .= $piece;

            if (false === $close) {
                $this->offset = \strlen($this->buffer);

                continue;
            }

            $this->offset = $close + 1;

            if (!$this->more() || $enclosure !== $this->buffer[$this->offset]) {
                return $text;
            }

            $this->spend($number, $bytes, $enclosure);
            $text .= $enclosure;
            ++$this->offset;
        }

        return $text;
    }

    /**
     * The field that ends its line: as `fgetcsv()` does, the "\r" of a "\r\n" ending is dropped, then, from a field
     * without an enclosure, one "\r" more; the line is blank when nothing is left before the second.
     *
     * @return array{string, bool, bool}
     */
    private function lastField(string $enclosed, string $outside, bool $quoted): array
    {
        $line = $enclosed.$this->withoutCarriageReturn($outside);

        if ($quoted) {
            return [$line, true, false];
        }

        return [$this->withoutCarriageReturn($line), true, '' === $line];
    }

    private function withoutCarriageReturn(string $text): string
    {
        return str_ends_with($text, "\r") ? substr($text, 0, -1) : $text;
    }

    /**
     * @throws ReadRefused when the record goes over the bytes of a row
     */
    private function spend(int $number, int &$bytes, string $piece): void
    {
        $bytes += \strlen($piece);

        if ($bytes > $this->limits->maxRowBytes) {
            throw ReadRefused::overLimit(\sprintf('The size of the record %d', $number), $this->limits->maxRowBytes);
        }
    }

    /**
     * Whether bytes are left to read, reading the next chunk once the buffer is spent.
     */
    private function more(): bool
    {
        if ($this->offset < \strlen($this->buffer)) {
            return true;
        }

        $chunk = fread($this->file, self::CHUNK_BYTES);
        $this->buffer = false === $chunk ? '' : $chunk;
        $this->offset = 0;

        return '' !== $this->buffer;
    }
}
