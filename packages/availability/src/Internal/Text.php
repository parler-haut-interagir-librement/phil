<?php

declare(strict_types=1);

namespace Phil\Availability\Internal;

/**
 * The bounds of the texts the library takes.
 *
 * @internal
 */
final class Text
{
    public const int MAX_ID_BYTES = 255;

    private function __construct()
    {
    }

    /**
     * An identifier of the application: 1 to 255 bytes of UTF-8, on one line.
     */
    public static function isId(string $value): bool
    {
        return \strlen($value) <= self::MAX_ID_BYTES && self::isLine($value, self::MAX_ID_BYTES);
    }

    /**
     * A text of one line, not blank, without a control character.
     */
    public static function isLine(string $value, int $length): bool
    {
        return self::isText($value, $length) && 1 !== preg_match('/[\t\r\n]/', $value);
    }

    /**
     * A text, not blank, without a control character other than a tab or a line break.
     */
    public static function isText(string $value, int $length): bool
    {
        return '' !== trim($value)
            && mb_check_encoding($value, 'UTF-8')
            && mb_strlen($value, 'UTF-8') <= $length
            && 1 !== preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value);
    }

    /**
     * Any text as one line of UTF-8, cut to a length.
     */
    public static function line(string $value, int $length): string
    {
        $line = preg_replace('/[\x00-\x1F\x7F]++/', ' ', mb_scrub($value, 'UTF-8')) ?? '';

        return trim(mb_substr(trim($line), 0, $length, 'UTF-8'));
    }
}
