<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use Normalizer;

/**
 * Text typed by a member, cleaned: white space folded, or lines kept, accented letters composed (NFC), and control or
 * format characters refused. A device types `é` as one character or as two, `e` and its accent: both are kept, counted
 * and compared as one.
 *
 * @internal
 */
final class PlainText
{
    /** A control or format character, but for the joiner that emojis are made of, which people do type. */
    private const string REFUSED = '\p{C}(?<!\x{200D})';

    private function __construct()
    {
    }

    /**
     * One line, its white space folded.
     *
     * @return string|null null when it is not UTF-8, is out of bounds, or holds a control or format character
     */
    public static function line(string $text, int $min, int $max): ?string
    {
        if (!self::readable($text, $max)) {
            return null;
        }

        $text = self::composed($text);

        return self::bounded(trim((string) preg_replace('/[\s\x{00A0}\x{2028}\x{2029}]+/u', ' ', $text)), $min, $max, '/'.self::REFUSED.'/u');
    }

    /**
     * Several lines: `\r\n` and `\r` become `\n`, trailing spaces are dropped, more than one blank line in a row
     * becomes one.
     *
     * @return string|null null when it is not UTF-8, is out of bounds, or holds another control or format character
     */
    public static function lines(string $text, int $min, int $max): ?string
    {
        if (!self::readable($text, $max)) {
            return null;
        }

        $text = (string) preg_replace('/\r\n?|\x{2028}|\x{2029}/u', "\n", self::composed($text));
        $lines = array_map(
            static fn (string $line): string => rtrim((string) preg_replace('/[\t\x{00A0}]/u', ' ', $line), ' '),
            explode("\n", $text),
        );

        return self::bounded(trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines))), $min, $max, '/(?!\n)'.self::REFUSED.'/u');
    }

    /**
     * The text as the searches compare it, without case: `Montréal` finds `MONTRÉAL`.
     */
    public static function key(string $text): string
    {
        return self::composed(mb_convert_case(self::composed($text), \MB_CASE_FOLD, 'UTF-8'));
    }

    private static function composed(string $text): string
    {
        return (string) Normalizer::normalize($text, Normalizer::FORM_C);
    }

    /**
     * Checked before any pattern runs: a character takes four bytes at most.
     */
    private static function readable(string $text, int $max): bool
    {
        return \strlen($text) <= 4 * $max && mb_check_encoding($text, 'UTF-8');
    }

    private static function bounded(string $text, int $min, int $max, string $refused): ?string
    {
        $length = mb_strlen($text, 'UTF-8');

        return $length < $min || $length > $max || 1 === preg_match($refused, $text) ? null : $text;
    }
}
