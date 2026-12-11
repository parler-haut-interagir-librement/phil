<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Doctrine;

use JsonException;
use Phil\Assessment\Exception\InvalidDocument;

/**
 * The JSON of the stored definitions and attempts, and the values the drivers give.
 *
 * @internal
 */
final class Json
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function encode(array $fields): string
    {
        return json_encode($fields, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @throws InvalidDocument when the stored text is not JSON
     */
    public static function decode(mixed $text): mixed
    {
        try {
            return json_decode(self::string($text), true, 64, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidDocument::because('A stored definition is not JSON.', $jsonException);
        }
    }

    public static function string(mixed $value): string
    {
        return match (true) {
            \is_string($value) => $value,
            \is_int($value) => (string) $value,
            default => throw InvalidDocument::because('A stored column holds a text.'),
        };
    }

    public static function int(mixed $value): int
    {
        return match (true) {
            \is_int($value) => $value,
            \is_string($value) && 1 === preg_match('/^-?\d{1,18}$/D', $value) => (int) $value,
            default => throw InvalidDocument::because('A stored column holds a whole number.'),
        };
    }
}
