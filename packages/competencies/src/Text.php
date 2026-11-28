<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * @internal the checks every identifier and text of the model shares; each answers what is wrong, or null
 */
final class Text
{
    public const int MAX_IDENTIFIER_BYTES = 255;

    private function __construct()
    {
    }

    /**
     * An identifier: UTF-8, not blank, 255 bytes at most, without a control character.
     */
    public static function identifierProblem(string $value): ?string
    {
        if ('' === trim($value)) {
            return 'is empty';
        }

        if (\strlen($value) > self::MAX_IDENTIFIER_BYTES) {
            return \sprintf('is longer than %d bytes', self::MAX_IDENTIFIER_BYTES);
        }

        return self::encodingProblem($value, '/[\x00-\x1F\x7F]/');
    }

    /**
     * A text: UTF-8, at most `$maxBytes` bytes, without a control character other than a tab or a line break; not
     * blank when it is required.
     */
    public static function textProblem(string $value, int $maxBytes, bool $required): ?string
    {
        if ($required && '' === trim($value)) {
            return 'is empty';
        }

        if (\strlen($value) > $maxBytes) {
            return \sprintf('is longer than %d bytes', $maxBytes);
        }

        return self::encodingProblem($value, '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/');
    }

    private static function encodingProblem(string $value, string $forbidden): ?string
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            return 'is not UTF-8';
        }

        return 1 === preg_match($forbidden, $value) ? 'holds a control character' : null;
    }
}
