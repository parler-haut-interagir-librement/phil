<?php

declare(strict_types=1);

namespace Phil\Credits\Internal;

use BackedEnum;
use Closure;
use JsonException;
use Phil\Credits\Exception\InvalidCredits;

/**
 * The strict reading of stored credits: an unknown key, a wrong type or a broken rule is refused with its place, such
 * as `groups[2].credits[0].name`, and nothing is guessed.
 *
 * @internal
 */
final class Reader
{
    /** Refused before parsing above it, and never written above it. */
    public const int MAX_BYTES = 16 * 1024 * 1024;

    private const int MAX_DEPTH = 12;

    /**
     * @throws InvalidCredits when the text is too large or not JSON
     */
    public static function json(string $json): mixed
    {
        self::checkSize($json);

        try {
            return json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidCredits::because(\sprintf('the stored credits are not JSON: %s', $jsonException->getMessage()));
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidCredits when the text would be too large to read back
     */
    public static function write(array $data): string
    {
        $json = json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        self::checkSize($json);

        return $json;
    }

    /**
     * @param list<string> $required
     * @param list<string> $optional
     *
     * @return array<string, mixed>
     */
    public static function object(mixed $data, string $path, array $required, array $optional = []): array
    {
        $object = self::map($data, $path);

        foreach ($required as $key) {
            if (!\array_key_exists($key, $object)) {
                throw InvalidCredits::at($path, \sprintf('no "%s"', $key));
            }
        }

        foreach (array_keys($object) as $key) {
            if (!\in_array($key, $required, true) && !\in_array($key, $optional, true)) {
                throw InvalidCredits::at($path, \sprintf('an unknown key "%s"', mb_substr($key, 0, 40)));
            }
        }

        return $object;
    }

    /**
     * @return array<string, mixed>
     */
    public static function map(mixed $data, string $path): array
    {
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw InvalidCredits::at($path, 'not an object');
        }

        $map = [];

        foreach ($data as $key => $value) {
            // PHP turns a key made of digits into an integer; no part of the credits has such a key.
            $map[\is_string($key) ? $key : throw InvalidCredits::at($path, \sprintf('an unknown key "%d"', $key))] = $value;
        }

        return $map;
    }

    /**
     * Each item of a list, read with its place.
     *
     * @template T
     *
     * @param Closure(mixed, string): T $read
     *
     * @return list<T>
     */
    public static function list(mixed $data, string $path, Closure $read): array
    {
        if (!\is_array($data) || !array_is_list($data)) {
            throw InvalidCredits::at($path, 'not a list');
        }

        $list = [];

        foreach ($data as $index => $item) {
            $list[] = $read($item, $path.'['.$index.']');
        }

        return $list;
    }

    public static function string(mixed $data, string $path): string
    {
        return \is_string($data) ? $data : throw InvalidCredits::at($path, 'not a string');
    }

    public static function bool(mixed $data, string $path): bool
    {
        return \is_bool($data) ? $data : throw InvalidCredits::at($path, 'not a boolean');
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function optionalString(array $object, string $key, string $path): ?string
    {
        return \array_key_exists($key, $object) ? self::string($object[$key], $path.'.'.$key) : null;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function optionalInt(array $object, string $key, string $path): ?int
    {
        $value = $object[$key] ?? null;

        if (\array_key_exists($key, $object) && !\is_int($value)) {
            throw InvalidCredits::at($path.'.'.$key, 'not an integer');
        }

        return \is_int($value) ? $value : null;
    }

    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T
     */
    public static function case(mixed $data, string $path, string $enum): BackedEnum
    {
        return $enum::tryFrom(self::string($data, $path)) ?? throw InvalidCredits::at($path, 'not a known value');
    }

    /**
     * Runs a constructor, and gives the rule it breaks the place of the part it builds.
     *
     * @template T
     *
     * @param Closure(): T $build
     *
     * @return T
     */
    public static function build(string $path, Closure $build): mixed
    {
        try {
            return $build();
        } catch (InvalidCredits $invalidCredits) {
            throw '' === $invalidCredits->path ? InvalidCredits::at($path, $invalidCredits->reason) : $invalidCredits;
        }
    }

    private static function checkSize(string $json): void
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidCredits::because(\sprintf('the stored credits are larger than %d bytes', self::MAX_BYTES));
        }
    }
}
