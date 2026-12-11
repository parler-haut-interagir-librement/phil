<?php

declare(strict_types=1);

namespace Phil\Assessment\Question;

use Phil\Assessment\Exception\InvalidQuestion;

/**
 * The rules of the identifiers and the texts of the library: an identifier is lower-case letters, digits, `_`, `.`
 * and `-`, 64 characters at most; a text has a bounded length.
 */
final class Identifier
{
    public const string PATTERN = '/^[a-z0-9][a-z0-9_.-]{0,63}$/D';

    private function __construct()
    {
    }

    /**
     * @throws InvalidQuestion when the identifier breaks the rule
     */
    public static function assert(string $identifier, string $what): string
    {
        if (1 !== preg_match(self::PATTERN, $identifier)) {
            throw InvalidQuestion::because(\sprintf('The %s identifier must be 1 to 64 lower-case letters, digits, "_", "." or "-", starting with a letter or a digit.', $what));
        }

        return $identifier;
    }

    /**
     * @throws InvalidQuestion when the text is empty, not UTF-8, or longer than allowed
     */
    public static function text(string $text, string $what, int $max, bool $empty = false): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidQuestion::because(\sprintf('The %s is not UTF-8.', $what));
        }

        if ((!$empty && '' === trim($text)) || mb_strlen($text) > $max) {
            throw InvalidQuestion::because(\sprintf('The %s must be %s%d characters at most.', $what, $empty ? '' : 'non-empty and ', $max));
        }

        return $text;
    }
}
