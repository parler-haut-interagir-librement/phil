<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use Phil\SearchQuery\Exception\PatternGaveUp;

/**
 * Regular expressions that tell "no match" from "PCRE gave up": taken for "nothing here", the second would leave the
 * parser on the same character forever.
 *
 * @internal
 */
final readonly class Pattern
{
    private function __construct()
    {
    }

    /**
     * @param string $text valid UTF-8
     *
     * @return array<array-key, string>|null
     */
    public static function match(string $pattern, string $text, int $offset = 0): ?array
    {
        return match (preg_match($pattern, $text, $match, 0, $offset)) {
            1 => $match,
            0 => null,
            false => throw new PatternGaveUp(preg_last_error_msg()),
        };
    }

    /**
     * @param string $text valid UTF-8
     */
    public static function replace(string $pattern, string $replacement, string $text): string
    {
        return preg_replace($pattern, $replacement, $text) ?? throw new PatternGaveUp(preg_last_error_msg());
    }
}
