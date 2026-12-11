<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidQuestion;

/**
 * The comparison of a short text to what a question accepts: the spaces at the ends removed and the others collapsed,
 * the case folded unless the question keeps it, and `*` in a pattern standing for any text, three times at most so that
 * no comparison backtracks without end.
 *
 * @internal
 */
final class TextMatch
{
    public const int MAX_WILDCARDS = 3;

    private function __construct()
    {
    }

    public static function normalize(string $text, bool $caseSensitive): string
    {
        $collapsed = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $caseSensitive ? $collapsed : mb_strtolower($collapsed);
    }

    /**
     * Whether the answer, normalized, matches the pattern.
     */
    public static function matches(string $pattern, string $answer, bool $caseSensitive): bool
    {
        $parts = explode('*', self::normalize($pattern, $caseSensitive));
        $expression = '/^'.implode('.*', array_map(static fn (string $part): string => preg_quote($part, '/'), $parts)).'$/Dus';

        return 1 === preg_match($expression, self::normalize($answer, $caseSensitive));
    }

    /**
     * @throws InvalidQuestion when the pattern is empty or has too many wildcards
     */
    public static function assertPattern(string $pattern, int $max): string
    {
        if ('' === trim(str_replace('*', '', $pattern)) || mb_strlen($pattern) > $max || substr_count($pattern, '*') > self::MAX_WILDCARDS || !mb_check_encoding($pattern, 'UTF-8')) {
            throw InvalidQuestion::because(\sprintf('A pattern holds text besides "*", %d characters at most and %d "*" at most.', $max, self::MAX_WILDCARDS));
        }

        return $pattern;
    }

    /**
     * Reads a short text answer.
     *
     * @throws InvalidAnswer when it is not a UTF-8 string within the length
     */
    public static function answer(mixed $input, int $max): string
    {
        if (!\is_string($input) || !mb_check_encoding($input, 'UTF-8')) {
            throw InvalidAnswer::because('not_text');
        }

        if (mb_strlen($input) > $max) {
            throw InvalidAnswer::because('too_long');
        }

        return $input;
    }

    /**
     * An order of the identifiers that follows the seed: the same seed gives the same order.
     *
     * @param array<string> $ids
     *
     * @return list<string>
     */
    public static function shuffle(array $ids, string $seed): array
    {
        $keys = [];

        foreach ($ids as $id) {
            $keys[$id] = hash('xxh128', $seed."\0".$id);
        }

        asort($keys, \SORT_STRING);

        return array_map(strval(...), array_keys($keys));
    }
}
