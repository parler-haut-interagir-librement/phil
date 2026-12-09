<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use Phil\EasyRead\Exception\InvalidVersion;

/**
 * The texts a person writes: one line, such as a barrier, a justification or a comment, and the body of a version.
 */
final class Text
{
    /** The most characters of one line. */
    public const int MAX_LINE = 500;

    /** The most characters of the body of a version. */
    public const int MAX_BODY = 100000;

    private function __construct()
    {
    }

    /**
     * One line of printable UTF-8, trimmed, of 1 to `MAX_LINE` characters.
     */
    public static function line(string $text, string $name): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw self::lineOutOfBounds($name);
        }

        $text = trim($text);
        $length = mb_strlen($text, 'UTF-8');

        if (0 === $length || $length > self::MAX_LINE || 1 === preg_match('/\p{C}/u', $text)) {
            throw self::lineOutOfBounds($name);
        }

        return $text;
    }

    /**
     * The body of a version: UTF-8 of 1 to `MAX_BODY` characters, its line ends made `\n`, trimmed, with no control
     * character other than the line end and the tab.
     */
    public static function body(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw self::bodyOutOfBounds();
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $length = mb_strlen($text, 'UTF-8');

        if (0 === $length || $length > self::MAX_BODY || 1 === preg_match('/[^\P{C}\n\t]/u', $text)) {
            throw self::bodyOutOfBounds();
        }

        return $text;
    }

    private static function lineOutOfBounds(string $name): InvalidVersion
    {
        return InvalidVersion::because(\sprintf('%s is one line of 1 to %d printable characters.', $name, self::MAX_LINE));
    }

    private static function bodyOutOfBounds(): InvalidVersion
    {
        return InvalidVersion::because(\sprintf('The text of a version is 1 to %d characters of UTF-8, without control characters other than line ends and tabs.', self::MAX_BODY));
    }
}
