<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Pdf;

/**
 * The few pieces of PDF syntax the reader of attachments needs: dictionaries found around a position and read to their
 * end, literal and hexadecimal strings decoded, text strings turned to UTF-8.
 *
 * @internal
 */
final class PdfSyntax
{
    /**
     * The offset of the `<<` that opens the dictionary a position lies in, at its own level; `null` when none does.
     */
    public static function opening(string $body, int $position): ?int
    {
        $depth = 0;

        for ($index = $position - 1; $index > 0; --$index) {
            $pair = substr($body, $index - 1, 2);

            if (')' === $body[$index] && !self::escaped($body, $index)) {
                $index = self::literalStart($body, $index);
            } elseif ('>>' === $pair) {
                ++$depth;
                --$index;
            } elseif ('<<' === $pair) {
                if (0 === $depth) {
                    return $index - 1;
                }

                --$depth;
                --$index;
            }
        }

        return null;
    }

    /**
     * The offset of the `(` that opens the literal string closed at an offset, read backwards; 0 when it does not open.
     */
    private static function literalStart(string $body, int $end): int
    {
        $depth = 0;

        for ($index = $end; $index > 0; --$index) {
            $char = $body[$index];

            if (('(' !== $char && ')' !== $char) || self::escaped($body, $index)) {
                continue;
            }

            $depth += ')' === $char ? 1 : -1;

            if (0 === $depth) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * Whether the character at an offset follows an odd number of backslashes.
     */
    private static function escaped(string $body, int $index): bool
    {
        $backslashes = 0;

        while ($index - $backslashes > 0 && '\\' === $body[$index - $backslashes - 1]) {
            ++$backslashes;
        }

        return 1 === $backslashes % 2;
    }

    /**
     * The dictionary whose `>>` ends just before an offset.
     */
    public static function dictionaryEndingAt(string $body, int $end): ?string
    {
        $start = self::opening($body, $end - 2);

        return null === $start ? null : substr($body, $start, $end - $start);
    }

    /**
     * The dictionary that opens at an offset, up to its own `>>`; strings are skipped, so that a bracket in a name does
     * not end it. `null` when it does not open there or does not close.
     */
    public static function dictionaryFrom(string $body, int $start): ?string
    {
        if ('<<' !== substr($body, $start, 2)) {
            return null;
        }

        $depth = 0;
        $length = \strlen($body);

        for ($index = $start; $index < $length; ++$index) {
            $char = $body[$index];

            if ('(' === $char) {
                $index = self::literalEnd($body, $index);
            } elseif ('<' === $char && '<' === ($body[$index + 1] ?? '')) {
                ++$depth;
                ++$index;
            } elseif ('>' === $char && '>' === ($body[$index + 1] ?? '')) {
                --$depth;
                ++$index;

                if (0 === $depth) {
                    return substr($body, $start, $index + 1 - $start);
                }
            }
        }

        return null;
    }

    /**
     * The strings a dictionary gives its own keys, its nested dictionaries left out, decoded to bytes.
     *
     * @return array<string, string>
     */
    public static function values(string $dictionary): array
    {
        $values = [];
        $depth = 0;
        $key = null;
        $length = \strlen($dictionary);

        for ($index = 0; $index < $length; ++$index) {
            $char = $dictionary[$index];
            $pair = substr($dictionary, $index, 2);

            if ('<<' === $pair || '>>' === $pair) {
                $depth += '<<' === $pair ? 1 : -1;
                ++$index;
                $key = null;
            } elseif ('/' === $char && 1 === preg_match('{\G/([^\s/<>\[\]()]*)}', $dictionary, $name, 0, $index)) {
                $index += \strlen($name[0]) - 1;
                $key = 1 === $depth && null === $key ? $name[1] : null;
            } elseif ('(' === $char || '<' === $char) {
                [$end, $value] = self::string($dictionary, $index);

                if (1 === $depth && null !== $key) {
                    $values[$key] ??= $value;
                }

                $index = $end;
                $key = null;
            } elseif (!str_contains(" \t\r\n\f\0", $char)) {
                // A value that is not a string — a number, a reference, an array — ends the key.
                $key = null;
            }
        }

        return $values;
    }

    /**
     * The string that opens at an offset, literal or hexadecimal: where it ends, and its bytes.
     *
     * @return array{int, string}
     */
    private static function string(string $dictionary, int $start): array
    {
        if ('(' === $dictionary[$start]) {
            $end = self::literalEnd($dictionary, $start);

            return [$end, self::literal(substr($dictionary, $start + 1, $end - $start - 1))];
        }

        $end = strpos($dictionary, '>', $start);
        $end = false === $end ? \strlen($dictionary) - 1 : $end;

        return [$end, self::hex(substr($dictionary, $start + 1, $end - $start - 1))];
    }

    /**
     * The offset of the `)` that closes the literal string opened at an offset, its nested and escaped brackets
     * included; the last offset when it does not close.
     */
    private static function literalEnd(string $body, int $start): int
    {
        $depth = 0;
        $length = \strlen($body);

        for ($index = $start; $index < $length; ++$index) {
            $char = $body[$index];

            if ('\\' === $char) {
                ++$index;
            } elseif ('(' === $char) {
                ++$depth;
            } elseif (')' === $char && 0 === --$depth) {
                return $index;
            }
        }

        return $length - 1;
    }

    /**
     * The bytes of a literal string, its escapes read.
     */
    public static function literal(string $raw): string
    {
        return (string) preg_replace_callback('{\\\\([0-7]{1,3}|\r\n|.)}s', static fn (array $escape): string => self::escape($escape[1]), $raw);
    }

    /**
     * What an escape stands for: a byte in octal, nothing for a line that goes on, a control character, or the character.
     */
    private static function escape(string $escaped): string
    {
        return match (true) {
            1 === preg_match('{^[0-7]+$}', $escaped) => \chr(octdec($escaped) & 0xFF),
            "\r\n" === $escaped, "\r" === $escaped, "\n" === $escaped => '',
            default => ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C"][$escaped] ?? $escaped,
        };
    }

    /**
     * The bytes of a hexadecimal string; an odd last digit is followed by a zero.
     */
    private static function hex(string $raw): string
    {
        $digits = (string) preg_replace('{[^0-9A-Fa-f]}', '', $raw);

        return sodium_hex2bin(1 === \strlen($digits) % 2 ? $digits.'0' : $digits);
    }

    /**
     * A text string as UTF-8: UTF-16 with its byte order mark, UTF-8 with its own, otherwise PDFDocEncoding, read as
     * Latin-1, which it matches for letters; without control characters, and cut at `MAX_TEXT` characters.
     */
    public static function text(string $bytes): string
    {
        $text = match (true) {
            str_starts_with($bytes, "\xFE\xFF") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($bytes, "\xFF\xFE") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($bytes, "\xEF\xBB\xBF") => mb_scrub(substr($bytes, 3), 'UTF-8'),
            default => mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1'),
        };

        return mb_substr(trim((string) preg_replace('{[\x00-\x1F\x7F]+}u', ' ', $text)), 0, PdfAttachments::MAX_TEXT);
    }
}
