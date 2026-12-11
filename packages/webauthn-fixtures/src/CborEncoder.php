<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

use InvalidArgumentException;

/**
 * Encodes PHP values as CBOR, as an authenticator would send them: integers, byte strings (`CborEncoder::bytes()`),
 * texts, lists, maps, booleans and null, each header in its shortest form.
 */
final class CborEncoder
{
    private function __construct()
    {
    }

    /**
     * A byte string, which the writer would otherwise take for a text.
     */
    public static function bytes(string $bytes): object
    {
        return new readonly class($bytes) {
            public function __construct(public string $bytes)
            {
            }
        };
    }

    public static function encode(mixed $value): string
    {
        return match (true) {
            \is_int($value) => $value >= 0 ? CborWriter::head(0, $value) : CborWriter::head(1, -1 - $value),
            \is_string($value) => CborWriter::head(3, \strlen($value)).$value,
            \is_bool($value) => $value ? "\xF5" : "\xF4",
            null === $value => "\xF6",
            \is_array($value) && array_is_list($value) => CborWriter::head(4, \count($value)).implode('', array_map(self::encode(...), $value)),
            \is_array($value) => CborWriter::head(5, \count($value)).implode('', array_map(static fn (int|string $key, mixed $item): string => self::encode($key).self::encode($item), array_keys($value), $value)),
            \is_object($value) && property_exists($value, 'bytes') && \is_string($value->bytes) => CborWriter::head(2, \strlen($value->bytes)).$value->bytes,
            default => throw new InvalidArgumentException('Not written.'),
        };
    }
}
