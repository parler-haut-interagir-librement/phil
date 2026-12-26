<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use Phil\SearchQuery\ParserLimits;

/**
 * Texts, between what is typed and what is kept.
 *
 * @internal
 */
final readonly class Plain
{
    /** What separates words, two characters without width that pasted texts carry among them. */
    public const string SPACE = '\s\p{Z}\p{Cc}\x{200B}\x{FEFF}';

    /** What a text may hold and stay a single word, without quotation marks. */
    private const string BARE = '/^(?=.*[\p{L}\p{N}])[\p{L}\p{N}#@.][\p{L}\p{M}\p{N}#@.+_\'’&\/*%-]*$/Du';

    private const int MAX_SEGMENTS = 20;

    private function __construct()
    {
    }

    /**
     * Every run of white space and control characters one space, nothing around them.
     *
     * @param string $text valid UTF-8
     */
    public static function clean(string $text): string
    {
        return trim(Pattern::replace('/['.self::SPACE.']+/u', ' ', $text));
    }

    /**
     * Whether a text is one the parser could have kept.
     */
    public static function isPlain(string $text): bool
    {
        return '' !== $text && mb_check_encoding($text, 'UTF-8') && self::clean($text) === $text && mb_strlen($text, 'UTF-8') <= ParserLimits::MAX_VALUE_CHARACTERS;
    }

    /**
     * How names are compared: whatever their case, and whichever apostrophe they are typed with.
     */
    public static function fold(string $text): string
    {
        return str_replace('’', "'", mb_convert_case($text, \MB_CASE_FOLD, 'UTF-8'));
    }

    /**
     * A path without slashes around it, `null` when it is not one: `.` and `..` are no part of a path.
     */
    public static function path(string $text): ?string
    {
        $path = trim($text, '/');
        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if (\in_array($segment, ['', '.', '..'], true) || str_contains($segment, '\\')) {
                return null;
            }
        }

        return \count($segments) <= self::MAX_SEGMENTS && self::isPlain($path) ? $path : null;
    }

    public static function quote(string $text): string
    {
        return '"'.addcslashes($text, '"\\').'"';
    }

    public static function bareOrQuoted(string $text): string
    {
        return null === Pattern::match(self::BARE, $text) ? self::quote($text) : $text;
    }
}
