<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

/**
 * Writes CBOR item by item: integers, byte and text strings, arrays and maps. Each method gives the encoded item, so
 * that items nest by concatenation, and `head()` writes a header alone: for input built by hand, malformed on purpose
 * included — a count that lies, a length past the end, a map whose keys repeat.
 */
final class CborWriter
{
    private function __construct()
    {
    }

    public static function int(int $value): string
    {
        return $value >= 0 ? self::head(0, $value) : self::head(1, -1 - $value);
    }

    public static function bytes(string $value): string
    {
        return self::head(2, \strlen($value)).$value;
    }

    public static function text(string $value): string
    {
        return self::head(3, \strlen($value)).$value;
    }

    /**
     * @param list<string> $items encoded items
     */
    public static function array(array $items): string
    {
        return self::head(4, \count($items)).implode('', $items);
    }

    /**
     * @param array<int|string, int|string> $entries integer keys, and integer or encoded values; a string key is text
     */
    public static function map(array $entries): string
    {
        $out = self::head(5, \count($entries));

        foreach ($entries as $key => $value) {
            $out .= (\is_int($key) ? self::int($key) : self::text($key)).(\is_int($value) ? self::int($value) : $value);
        }

        return $out;
    }

    public static function head(int $major, int $argument): string
    {
        $type = $major << 5;

        return match (true) {
            $argument < 24 => pack('C', $type | $argument),
            $argument < 0x100 => pack('CC', $type | 24, $argument),
            $argument < 0x10000 => pack('Cn', $type | 25, $argument),
            $argument < 0x100000000 => pack('CN', $type | 26, $argument),
            default => pack('CJ', $type | 27, $argument),
        };
    }
}
