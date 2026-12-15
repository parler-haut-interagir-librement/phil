<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Internal;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;

/**
 * The rules every text of the information follows, so that what is stored reads back the same.
 *
 * @internal
 */
final class Text
{
    public const int ID = 64;

    /** A clear door width or a step height above 10 m is a typing error, not a building. */
    public const int MAX_MILLIMETRES = 10_000;

    /**
     * Letters, digits, dots, dashes and underscores: an id goes in URLs and anchors.
     */
    public static function id(string $id, string $name): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $id)) {
            throw InvalidAccessibilityInfo::because(\sprintf('the %s is not an id of letters, digits, dots, dashes and underscores, %d at most', $name, self::ID));
        }

        return $id;
    }

    /**
     * A line of UTF-8 without control characters or surrounding spaces, `$max` characters at most.
     */
    public static function line(string $text, string $name, int $max): string
    {
        return self::text($text, $name, $max, '/^[^\p{Cc}]+$/Du');
    }

    /**
     * Like a line, with line feeds between paragraphs: descriptions are read aloud and printed as written.
     */
    public static function block(string $text, string $name, int $max): string
    {
        return self::text($text, $name, $max, '/^(?:[^\p{Cc}]|\n)+$/Du');
    }

    public static function millimetres(int $millimetres, string $name): int
    {
        if ($millimetres < 1 || $millimetres > self::MAX_MILLIMETRES) {
            throw InvalidAccessibilityInfo::because(\sprintf('the %s is not from 1 to %d millimetres', $name, self::MAX_MILLIMETRES));
        }

        return $millimetres;
    }

    private static function text(string $text, string $name, int $max, string $pattern): string
    {
        if ('' === $text) {
            throw InvalidAccessibilityInfo::because(\sprintf('the %s is empty', $name));
        }

        if (1 !== preg_match($pattern, $text)) {
            throw InvalidAccessibilityInfo::because(\sprintf('the %s is not UTF-8 without control characters', $name));
        }

        if (trim($text) !== $text) {
            throw InvalidAccessibilityInfo::because(\sprintf('the %s has surrounding spaces', $name));
        }

        if (mb_strlen($text) > $max) {
            throw InvalidAccessibilityInfo::because(\sprintf('the %s is longer than %d characters', $name, $max));
        }

        return $text;
    }
}
