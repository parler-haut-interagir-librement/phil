<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * The reading of a press kit kept as an array, such as the JSON of a store: each value of the expected type, or
 * InvalidPressKit, never a PHP error.
 *
 * @internal
 */
final readonly class Values
{
    public const string INSTANT = 'Y-m-d\TH:i:s\Z';

    /** The same, or the hour of a place with its offset: 2026-12-26T00:00:00+01:00. */
    public const string DATED = 'Y-m-d\TH:i:sp';

    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function string(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return \is_string($value) ? $value : throw InvalidPressKit::because(\sprintf('The value "%s" is not text.', $key));
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function optional(array $values, string $key): ?string
    {
        return null === ($values[$key] ?? null) ? null : self::string($values, $key);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function bool(array $values, string $key): bool
    {
        $value = $values[$key] ?? null;

        return \is_bool($value) ? $value : throw InvalidPressKit::because(\sprintf('The value "%s" is not true or false.', $key));
    }

    /**
     * A list of arrays, each read by the callable.
     *
     * @template T
     *
     * @param array<array-key, mixed>              $values
     * @param callable(array<array-key, mixed>): T $read
     *
     * @return list<T>
     *
     * @throws InvalidPressKit
     */
    public static function list(array $values, string $key, callable $read): array
    {
        $list = [];

        foreach (self::items($values, $key) as $item) {
            $list[] = \is_array($item) ? $read($item) : throw InvalidPressKit::because(\sprintf('An item of "%s" is not an object.', $key));
        }

        return $list;
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<string>
     *
     * @throws InvalidPressKit
     */
    public static function strings(array $values, string $key): array
    {
        $list = [];

        foreach (self::items($values, $key) as $item) {
            $list[] = \is_string($item) ? $item : throw InvalidPressKit::because(\sprintf('An item of "%s" is not text.', $key));
        }

        return $list;
    }

    /**
     * An instant written `2026-12-08T19:00:00Z`, in UTC to the second.
     *
     * @throws InvalidPressKit
     */
    public static function instant(string $value, string $what): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat(self::INSTANT, $value, new DateTimeZone('UTC'));

        if (false === $instant || $instant->format(self::INSTANT) !== $value) {
            throw InvalidPressKit::because(\sprintf('The %s is an instant in UTC written 2026-12-08T19:00:00Z; "%s" is not.', $what, $value));
        }

        return $instant;
    }

    /**
     * A date with its hour and its offset from UTC, so that its day stays the one it was given.
     *
     * @throws InvalidPressKit
     */
    public static function dated(string $value, string $what): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(self::DATED, $value);

        if (false === $date || $date->format(self::DATED) !== $value) {
            throw InvalidPressKit::because(\sprintf('The %s is written 2026-12-26T00:00:00Z, or with its offset from UTC, 2026-12-26T00:00:00+01:00; "%s" is not.', $what, $value));
        }

        return $date;
    }

    /**
     * The instant in UTC, to the second.
     */
    public static function utc(DateTimeImmutable $instant): DateTimeImmutable
    {
        return self::instant($instant->setTimezone(new DateTimeZone('UTC'))->format(self::INSTANT), 'instant');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<mixed>
     *
     * @throws InvalidPressKit
     */
    private static function items(array $values, string $key): array
    {
        $items = $values[$key] ?? [];

        return \is_array($items) && array_is_list($items) ? $items : throw InvalidPressKit::because(\sprintf('The value "%s" is not a list.', $key));
    }
}
