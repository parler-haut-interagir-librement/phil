<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain\Paste;

use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\Quantity;

/**
 * Lines pasted from a spreadsheet or typed, one per sellable: `code` or `code quantity`, the two separated by a tab, a
 * semicolon, a comma or spaces, read in that order of preference so that a spreadsheet's columns win over the spaces a
 * cell may hold. A code alone asks for one unit, as a scan does. Blank lines are skipped but keep the numbering, so
 * that a line is reported by the number the buyer sees in their own text.
 *
 * Text past the size or line limits is refused whole, before anything is read: a paste is untrusted input.
 */
final readonly class PastedText
{
    /** The longest identifier a sellable reference holds. */
    public const int MAX_CODE_LENGTH = 128;

    /**
     * @param list<PastedLine> $lines
     */
    private function __construct(
        public array $lines,
    ) {
    }

    /**
     * @param int $maxLines the most non-blank lines read
     * @param int $maxBytes the longest text read, in bytes
     *
     * @throws QuickOrderRefused when the text is longer than either limit
     */
    public static function parse(string $text, int $maxLines, int $maxBytes): self
    {
        if (\strlen($text) > $maxBytes) {
            throw QuickOrderRefused::because(\sprintf('A paste holds at most %d bytes.', $maxBytes));
        }

        if (str_starts_with($text, "\u{FEFF}")) {
            $text = substr($text, 3);
        }

        $rows = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $filled = array_filter($rows, static fn (string $row): bool => '' !== trim($row));

        if (\count($filled) > $maxLines) {
            throw QuickOrderRefused::because(\sprintf('A paste holds at most %d lines.', $maxLines));
        }

        $lines = [];

        foreach ($filled as $index => $row) {
            $lines[] = self::line($index + 1, $row);
        }

        return new self($lines);
    }

    private static function line(int $number, string $row): PastedLine
    {
        $fields = self::fields($row);

        if ([] === $fields || \count($fields) > 2) {
            return PastedLine::unreadable($number);
        }

        $code = $fields[0];

        if (1 !== preg_match('/^[\x21-\x7E]{1,'.self::MAX_CODE_LENGTH.'}$/D', $code)) {
            return PastedLine::unreadable($number);
        }

        $quantity = $fields[1] ?? '1';

        if (1 !== preg_match('/^[+-]?\d+$/D', $quantity)) {
            return PastedLine::unreadable($number);
        }

        // A run of digits past PHP_INT_MAX casts to PHP_INT_MAX, which is refused too.
        if (!Quantity::isValid((int) $quantity)) {
            return PastedLine::quantityRefused($number, $code);
        }

        return PastedLine::read($number, $code, (int) $quantity);
    }

    /**
     * @return list<string> the fields of the row, trailing empty cells dropped
     */
    private static function fields(string $row): array
    {
        $separator = match (true) {
            str_contains($row, "\t") => "\t",
            str_contains($row, ';') => ';',
            str_contains($row, ',') => ',',
            default => null,
        };

        // Without a tab, the spaces are the only blanks left between the fields.
        $fields = null === $separator
            ? array_values(array_filter(explode(' ', $row), static fn (string $field): bool => '' !== $field))
            : array_map(trim(...), explode($separator, $row));

        while ([] !== $fields && '' === array_last($fields)) {
            array_pop($fields);
        }

        return $fields;
    }
}
