<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;

/**
 * Reads the values of an array kept in JSON, refusing a value of another type rather than casting it.
 *
 * @internal
 */
final class Values
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function string(array $values, string $key): string
    {
        return \is_string($values[$key] ?? null) ? $values[$key] : throw InvalidCoupon::because(\sprintf('"%s" is not text.', $key));
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function nullableString(array $values, string $key): ?string
    {
        return null === ($values[$key] ?? null) ? null : self::string($values, $key);
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function int(array $values, string $key): int
    {
        return \is_int($values[$key] ?? null) ? $values[$key] : throw InvalidCoupon::because(\sprintf('"%s" is not an integer.', $key));
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function nullableInt(array $values, string $key): ?int
    {
        return null === ($values[$key] ?? null) ? null : self::int($values, $key);
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function bool(array $values, string $key): bool
    {
        return \is_bool($values[$key] ?? null) ? $values[$key] : throw InvalidCoupon::because(\sprintf('"%s" is not a boolean.', $key));
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<string>
     */
    public static function strings(array $values, string $key): array
    {
        $list = $values[$key] ?? null;

        if (!\is_array($list) || !array_is_list($list) || [] !== array_filter($list, static fn (mixed $value): bool => !\is_string($value))) {
            throw InvalidCoupon::because(\sprintf('"%s" is not a list of text.', $key));
        }

        /** @var list<string> $list */
        return $list;
    }

    /**
     * A date written by `date()`, in UTC.
     *
     * @param array<array-key, mixed> $values
     */
    public static function dateTime(array $values, string $key): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', self::string($values, $key), new DateTimeZone('UTC'));

        return false === $date ? throw InvalidCoupon::because(\sprintf('"%s" is not a date.', $key)) : $date;
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function nullableDate(array $values, string $key): ?DateTimeImmutable
    {
        return null === ($values[$key] ?? null) ? null : self::dateTime($values, $key);
    }

    /**
     * Writes a date in UTC, to the second, as `nullableDate()` reads it.
     */
    public static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
