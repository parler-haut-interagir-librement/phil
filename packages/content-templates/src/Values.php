<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

use Phil\ContentTemplates\Exception\InvalidFill;
use Stringable;

/**
 * The checks of a value written into a template.
 *
 * @internal
 */
final class Values
{
    public const int MAX_LENGTH = 10_000;

    private function __construct()
    {
    }

    /**
     * The value as a string: valid UTF-8, at most 10 000 characters, line breaks and tabs as the only control
     * characters, `\r\n` and `\r` written `\n`.
     *
     * @throws InvalidFill when it is not
     */
    public static function text(mixed $value, string $what): string
    {
        if (null === $value) {
            return '';
        }

        if (!\is_string($value) && !\is_int($value) && !\is_float($value) && !$value instanceof Stringable) {
            throw InvalidFill::because($what.' is not a text');
        }

        $text = str_replace(["\r\n", "\r"], "\n", (string) $value);

        if (!mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > self::MAX_LENGTH || 1 === preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $text)) {
            throw InvalidFill::because($what.' is not UTF-8, is longer than 10 000 characters or holds a control character');
        }

        return $text;
    }
}
