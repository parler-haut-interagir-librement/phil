<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Internal;

use Phil\WebauthnStepUp\Exception\MalformedInput;

/**
 * The part of CBOR (RFC 8949) that COSE keys and the extensions of authenticator data use: integers, byte and text
 * strings, arrays, maps, and the simple values an extension may carry. Lengths are definite, every length is checked
 * against the bytes left before anything is read, nesting stops at eight levels, a map holds integer or text keys
 * without duplicates, and tags and floats are refused. Byte and text strings both come back as PHP strings; a text
 * string must be UTF-8.
 *
 * @internal
 */
final class Cbor
{
    public const int MAX_DEPTH = 8;

    private function __construct()
    {
    }

    /**
     * Reads one item that fills the bytes.
     *
     * @throws MalformedInput when the bytes are not one well-formed item of the supported part
     */
    public static function decode(string $bytes): mixed
    {
        [$value, $end] = self::decodeAt($bytes, 0);

        if ($end !== \strlen($bytes)) {
            throw MalformedInput::because('The CBOR item is followed by more bytes.');
        }

        return $value;
    }

    /**
     * Reads one item that starts at the offset.
     *
     * @return array{mixed, int} the value, and the offset just after the item
     *
     * @throws MalformedInput when no well-formed item of the supported part starts there
     */
    public static function decodeAt(string $bytes, int $offset): array
    {
        return self::item($bytes, $offset, 0);
    }

    /**
     * @return array{mixed, int}
     */
    private static function item(string $bytes, int $offset, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw MalformedInput::because('The CBOR item is nested too deep.');
        }

        $initial = self::byte($bytes, $offset);
        $major = $initial >> 5;
        $info = $initial & 0x1F;

        if (7 === $major) {
            return self::simple($offset + 1, $info);
        }

        [$argument, $offset] = self::argument($bytes, $offset + 1, $info);

        return match ($major) {
            0 => [$argument, $offset],
            1 => [-1 - $argument, $offset],
            2, 3 => self::text($bytes, $offset, $argument, 3 === $major),
            4 => self::array($bytes, $offset, $argument, $depth),
            5 => self::map($bytes, $offset, $argument, $depth),
            default => throw MalformedInput::because('CBOR tags are not read.'),
        };
    }

    /**
     * @return array{int, int}
     */
    private static function argument(string $bytes, int $offset, int $info): array
    {
        if ($info < 24) {
            return [$info, $offset];
        }

        $size = match ($info) {
            24 => 1,
            25 => 2,
            26 => 4,
            27 => 8,
            default => throw MalformedInput::because('CBOR lengths are definite.'),
        };
        $value = 0;

        for ($i = 0; $i < $size; ++$i) {
            if ($value > (\PHP_INT_MAX >> 8)) {
                throw MalformedInput::because('The CBOR integer does not fit in a PHP integer.');
            }

            $value = ($value << 8) | self::byte($bytes, $offset + $i);
        }

        return [$value, $offset + $size];
    }

    /**
     * @return array{string, int}
     */
    private static function text(string $bytes, int $offset, int $length, bool $utf8): array
    {
        if ($length > \strlen($bytes) - $offset) {
            throw MalformedInput::because('The CBOR string is cut short.');
        }

        $value = substr($bytes, $offset, $length);

        if ($utf8 && !mb_check_encoding($value, 'UTF-8')) {
            throw MalformedInput::because('The CBOR text is not UTF-8.');
        }

        return [$value, $offset + $length];
    }

    /**
     * @return array{list<mixed>, int}
     */
    private static function array(string $bytes, int $offset, int $count, int $depth): array
    {
        if ($count > \strlen($bytes) - $offset) {
            throw MalformedInput::because('The CBOR array is cut short.');
        }

        $values = [];

        for ($i = 0; $i < $count; ++$i) {
            [$values[], $offset] = self::item($bytes, $offset, $depth + 1);
        }

        return [$values, $offset];
    }

    /**
     * @return array{array<int|string, mixed>, int}
     */
    private static function map(string $bytes, int $offset, int $count, int $depth): array
    {
        if (2 * $count > \strlen($bytes) - $offset) {
            throw MalformedInput::because('The CBOR map is cut short.');
        }

        $map = [];

        for ($i = 0; $i < $count; ++$i) {
            [$key, $offset] = self::item($bytes, $offset, $depth + 1);

            if (!\is_int($key) && !\is_string($key)) {
                throw MalformedInput::because('A CBOR map key is an integer or a string.');
            }

            if (\array_key_exists($key, $map)) {
                throw MalformedInput::because('A CBOR map holds each key once.');
            }

            [$map[$key], $offset] = self::item($bytes, $offset, $depth + 1);
        }

        return [$map, $offset];
    }

    /**
     * @return array{bool|null, int}
     */
    private static function simple(int $offset, int $info): array
    {
        return match ($info) {
            20 => [false, $offset],
            21 => [true, $offset],
            22, 23 => [null, $offset],
            default => throw MalformedInput::because('Only false, true, null and undefined are read among the CBOR simple values and floats.'),
        };
    }

    private static function byte(string $bytes, int $offset): int
    {
        if ($offset >= \strlen($bytes)) {
            throw MalformedInput::because('The CBOR item is cut short.');
        }

        return \ord($bytes[$offset]);
    }
}
