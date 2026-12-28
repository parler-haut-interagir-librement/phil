<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use JsonException;
use Phil\ContentArchive\Exception\InvalidArchive;

/**
 * JSON written for people to read, and read without trust.
 *
 * @internal
 */
final class Json
{
    public const int MAX_DEPTH = 24;

    public static function encode(mixed $data): string
    {
        try {
            return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION)."\n";
        } catch (JsonException $jsonException) {
            throw InvalidArchive::because('A part of the archive cannot be written as JSON.', $jsonException);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function decode(string $json, string $what, JsonValues $values): array
    {
        $values->take($json);

        try {
            return self::map(json_decode($json, true, self::MAX_DEPTH + 1, \JSON_THROW_ON_ERROR), $what);
        } catch (JsonException $jsonException) {
            throw InvalidArchive::because(\sprintf('%s is not JSON, or nests deeper than %d levels.', $what, self::MAX_DEPTH), $jsonException);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function map(mixed $value, string $what): array
    {
        return \is_array($value) ? $value : throw InvalidArchive::because($what.' is not a JSON object.');
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $value, string $what): array
    {
        return \is_array($value) && array_is_list($value) ? $value : throw InvalidArchive::because($what.' is not a JSON array.');
    }

    public static function string(mixed $value, string $what): string
    {
        return \is_string($value) ? $value : throw InvalidArchive::because($what.' is not a text.');
    }

    public static function size(mixed $value, string $what): int
    {
        return \is_int($value) && $value >= 0 ? $value : throw InvalidArchive::because($what.' is not a size.');
    }
}
