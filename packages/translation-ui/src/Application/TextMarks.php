<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

/**
 * Invisible marks around a text, which say in the finished page which segment it comes from. They are characters of
 * the private use area of plane 16 — no font of icons uses them — and pass through the escaping of a template, an
 * attribute or a JSON string. The number they carry is written with such characters too, so that nothing of it is left
 * in a slug or a truncated text.
 */
final class TextMarks
{
    /** What opens a marked text, ends its number and closes it. */
    public const string OPEN = "\u{10FFF0}";

    public const string NUMBERED = "\u{10FFF1}";

    public const string CLOSE = "\u{10FFF2}";

    private const int DIGIT_ZERO = 0x10FFE0;

    /** Each mark in bytes, in a JSON or JavaScript string, as a character reference, or in the query of an address. */
    private const string ANY = '/\xF4\x8F\xBF[\xA0-\xB2]|\\\\u[dD][bB][fF][fF]\\\\u[dD][fF](?:[eE][0-9a-fA-F]|[fF][0-2])|&#[xX]10[fF][fF](?:[eE][0-9a-fA-F]|[fF][0-2]);|%[fF]4%8[fF]%[bB][fF]%(?:[aA][0-9a-fA-F]|[bB][0-2])/';

    private function __construct()
    {
    }

    public static function wrap(int $number, string $text): string
    {
        $digits = implode('', array_map(static fn (string $digit): string => mb_chr(self::DIGIT_ZERO + (int) hexdec($digit), 'UTF-8'), str_split(dechex($number))));

        return self::OPEN.$digits.self::NUMBERED.self::strip($text).self::CLOSE;
    }

    /**
     * A marked text cut at its marks: the number of the segment that opens, `false` where one closes, and the texts
     * between.
     *
     * @return list<int|string|false>
     */
    public static function split(string $text): array
    {
        $pieces = preg_split('/(\x{10FFF0}[\x{10FFE0}-\x{10FFEF}]{1,8}\x{10FFF1}|\x{10FFF2})/u', $text, flags: \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY);

        if (false === $pieces) {
            return [self::strip($text)];
        }

        return array_map(static fn (string $piece): int|string|false => match (true) {
            self::CLOSE === $piece => false,
            str_starts_with($piece, self::OPEN) && str_ends_with($piece, self::NUMBERED) => self::number($piece),
            default => self::strip($piece),
        }, $pieces);
    }

    /**
     * Whether a text may hold marks, in any of their forms.
     */
    public static function isIn(string $text): bool
    {
        return 1 === preg_match(self::ANY, $text);
    }

    public static function strip(string $text): string
    {
        return preg_replace(self::ANY, '', $text) ?? $text;
    }

    private static function number(string $mark): int
    {
        $digits = array_map(static fn (string $character): string => dechex(mb_ord($character, 'UTF-8') - self::DIGIT_ZERO), \array_slice(mb_str_split($mark, 1, 'UTF-8'), 1, -1));

        return (int) hexdec(implode('', $digits));
    }
}
