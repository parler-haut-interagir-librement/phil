<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Internal;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use JsonException;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;

/**
 * The strict reading of stored information: an unknown key, a wrong type or a broken rule is refused with its place,
 * such as `entrances[2].doorWidthMm`, and nothing is guessed.
 *
 * @internal
 */
final class Reader
{
    /** Information at all its limits stays under it: larger is refused before parsing. */
    public const int MAX_BYTES = 2 * 1024 * 1024;

    private const int MAX_DEPTH = 4;

    private const string MOMENT = DateTimeInterface::ATOM;

    /**
     * @throws InvalidAccessibilityInfo when the text is too large or not JSON
     */
    public static function json(string $json): mixed
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidAccessibilityInfo::because(\sprintf('the stored information is larger than %d bytes', self::MAX_BYTES));
        }

        try {
            return json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidAccessibilityInfo::because(\sprintf('the stored information is not JSON: %s', $jsonException->getMessage()));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function write(array $data): string
    {
        return json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    public static function writeMoment(DateTimeImmutable $moment): string
    {
        return $moment->format(self::MOMENT);
    }

    /**
     * A moment as `writeMoment()` writes it, with its offset; 30 February is refused, never moved to March.
     */
    public static function moment(mixed $data, string $path): DateTimeImmutable
    {
        $text = self::string($data, $path);
        $moment = DateTimeImmutable::createFromFormat(self::MOMENT, $text);

        if (false === $moment || $moment->format(self::MOMENT) !== $text) {
            throw InvalidAccessibilityInfo::at($path, \sprintf('"%s" is not a moment written YYYY-MM-DDTHH:MM:SS+HH:MM', $text));
        }

        return $moment;
    }

    /**
     * @param list<string> $required
     * @param list<string> $optional
     *
     * @return array<string, mixed>
     */
    public static function object(mixed $data, string $path, array $required, array $optional = []): array
    {
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw InvalidAccessibilityInfo::at($path, 'not an object');
        }

        $object = [];

        foreach ($required as $key) {
            if (!\array_key_exists($key, $data)) {
                throw InvalidAccessibilityInfo::at($path, \sprintf('no "%s"', $key));
            }

            $object[$key] = $data[$key];
        }

        foreach ($optional as $key) {
            if (\array_key_exists($key, $data)) {
                $object[$key] = $data[$key];
            }
        }

        foreach (array_keys($data) as $key) {
            if (!\array_key_exists($key, $object)) {
                throw InvalidAccessibilityInfo::at($path, \sprintf('an unknown key "%s"', $key));
            }
        }

        return $object;
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $data, string $path): array
    {
        if (!\is_array($data) || !array_is_list($data)) {
            throw InvalidAccessibilityInfo::at($path, 'not a list');
        }

        return $data;
    }

    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return list<T>
     */
    public static function cases(mixed $data, string $path, string $enum): array
    {
        $cases = [];

        foreach (self::list($data, $path) as $index => $item) {
            $cases[] = self::case($item, $path.'['.$index.']', $enum);
        }

        return $cases;
    }

    public static function string(mixed $data, string $path): string
    {
        if (!\is_string($data)) {
            throw InvalidAccessibilityInfo::at($path, 'not a string');
        }

        return $data;
    }

    public static function bool(mixed $data, string $path): bool
    {
        if (!\is_bool($data)) {
            throw InvalidAccessibilityInfo::at($path, 'not a boolean');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function optionalString(array $object, string $key, string $path): ?string
    {
        return \array_key_exists($key, $object) ? self::string($object[$key], self::place($path, $key)) : null;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function optionalInt(array $object, string $key, string $path): ?int
    {
        return \array_key_exists($key, $object) ? self::int($object[$key], self::place($path, $key)) : null;
    }

    private static function place(string $path, string $key): string
    {
        return '' === $path ? $key : $path.'.'.$key;
    }

    public static function int(mixed $data, string $path): int
    {
        if (!\is_int($data)) {
            throw InvalidAccessibilityInfo::at($path, 'not an integer');
        }

        return $data;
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
        $value = self::string($data, $path);

        return $enum::tryFrom($value) ?? throw InvalidAccessibilityInfo::at($path, \sprintf('"%s" is not a known value', $value));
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
        } catch (InvalidAccessibilityInfo $invalidAccessibilityInfo) {
            if ('' !== $invalidAccessibilityInfo->path || '' === $path) {
                throw $invalidAccessibilityInfo;
            }

            throw InvalidAccessibilityInfo::at($path, $invalidAccessibilityInfo->reason);
        }
    }
}
