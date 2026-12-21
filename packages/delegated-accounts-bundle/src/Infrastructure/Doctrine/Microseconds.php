<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Instants kept as whole microseconds since the Unix epoch in a BIGINT column: compared and sorted by the database on
 * every platform, and read back to the microsecond, in UTC: about 292,000 years on either side of 1970.
 */
final class Microseconds
{
    private const int PER_SECOND = 1_000_000;

    /** The seconds whose microseconds still fit in a signed 64-bit integer, with room for the fraction. */
    private const int LIMIT = 9_223_372_036_853;

    private function __construct()
    {
    }

    /**
     * @throws InvalidArgumentException when the instant is beyond what a BIGINT holds
     */
    public static function of(DateTimeImmutable $instant): int
    {
        $seconds = $instant->getTimestamp();

        if ($seconds < -self::LIMIT || $seconds > self::LIMIT) {
            throw new InvalidArgumentException(\sprintf('The instant %s is beyond what the store keeps.', $instant->format(\DATE_ATOM)));
        }

        return $seconds * self::PER_SECOND + $instant->getMicrosecond();
    }

    public static function toInstant(mixed $value): DateTimeImmutable
    {
        $microseconds = self::integer($value);
        $seconds = intdiv($microseconds, self::PER_SECOND);
        $fraction = $microseconds % self::PER_SECOND;

        // intdiv() rounds toward zero: before the epoch, the fraction is taken from the second before.
        if ($fraction < 0) {
            --$seconds;
            $fraction += self::PER_SECOND;
        }

        return new DateTimeImmutable('@'.$seconds)->setTimezone(new DateTimeZone('UTC'))->setMicrosecond($fraction);
    }

    public static function toNullableInstant(mixed $value): ?DateTimeImmutable
    {
        return null === $value ? null : self::toInstant($value);
    }

    /**
     * An integer column as the driver gives it: an integer, or its decimal string on drivers that return text.
     */
    public static function integer(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        if (\is_string($value) && 1 === preg_match('/^-?\d{1,19}$/D', $value)) {
            return (int) $value;
        }

        throw new UnexpectedValueException(\sprintf('A stored instant or flag must be an integer, %s given.', get_debug_type($value)));
    }
}
