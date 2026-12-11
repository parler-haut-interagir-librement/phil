<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Internal;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Phil\MealPlanning\Exception\InvalidMealPlan;

/**
 * The strict reading of a stored plan: an unknown key, a wrong type or a broken rule is refused with its place, such
 * as `meals[2].courses[1].dishes[0]`, and nothing is guessed.
 *
 * @internal
 */
final class Reader
{
    /** A plan at its limits of dishes, meals and guests stays under it: larger is refused before parsing. */
    public const int MAX_BYTES = 8 * 1024 * 1024;

    private const int MAX_DEPTH = 7;

    private const string DAY = 'Y-m-d';

    /**
     * @throws InvalidMealPlan when the text is too large or not JSON
     */
    public static function json(string $json): mixed
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidMealPlan::because(\sprintf('the stored plan is larger than %d bytes', self::MAX_BYTES));
        }

        try {
            return json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidMealPlan::because(\sprintf('the stored plan is not JSON: %s', $jsonException->getMessage()));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function write(array $data): string
    {
        return json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    public static function writeDay(DateTimeImmutable $day): string
    {
        return $day->format(self::DAY);
    }

    /**
     * A day as `writeDay()` writes it; 30 February is refused, never moved to March. Its time is the plan's to drop.
     */
    public static function day(mixed $data, string $path): DateTimeImmutable
    {
        $text = self::string($data, $path);
        $day = DateTimeImmutable::createFromFormat(self::DAY, $text, new DateTimeZone('UTC'));

        if (false === $day || $day->format(self::DAY) !== $text) {
            throw InvalidMealPlan::at($path, \sprintf('"%s" is not a day written YYYY-MM-DD', $text));
        }

        return $day;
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
            throw InvalidMealPlan::at($path, 'not an object');
        }

        $object = [];

        foreach ($required as $key) {
            if (!\array_key_exists($key, $data)) {
                throw InvalidMealPlan::at($path, \sprintf('no "%s"', $key));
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
                throw InvalidMealPlan::at($path, \sprintf('an unknown key "%s"', $key));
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
            throw InvalidMealPlan::at($path, 'not a list');
        }

        return $data;
    }

    /**
     * @return list<string>
     */
    public static function strings(mixed $data, string $path): array
    {
        $strings = [];

        foreach (self::list($data, $path) as $index => $item) {
            $strings[] = self::string($item, $path.'['.$index.']');
        }

        return $strings;
    }

    public static function string(mixed $data, string $path): string
    {
        if (!\is_string($data)) {
            throw InvalidMealPlan::at($path, 'not a string');
        }

        return $data;
    }

    public static function int(mixed $data, string $path): int
    {
        if (!\is_int($data)) {
            throw InvalidMealPlan::at($path, 'not an integer');
        }

        return $data;
    }

    public static function bool(mixed $data, string $path): bool
    {
        if (!\is_bool($data)) {
            throw InvalidMealPlan::at($path, 'not a boolean');
        }

        return $data;
    }

    /**
     * The cases of a backed enum, written by their values.
     *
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

        return $enum::tryFrom($value) ?? throw InvalidMealPlan::at($path, \sprintf('"%s" is not a known value', $value));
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
        } catch (InvalidMealPlan $invalidMealPlan) {
            if ('' !== $invalidMealPlan->path || '' === $path) {
                throw $invalidMealPlan;
            }

            throw InvalidMealPlan::at($path, $invalidMealPlan->reason);
        }
    }
}
