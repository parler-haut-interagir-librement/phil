<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The dates of an invoice are days: the day an instant falls on where it was taken, kept at midnight UTC so that two
 * days compare and subtract the same on every server.
 *
 * @internal
 */
final readonly class Day
{
    private function __construct()
    {
    }

    public static function of(DateTimeImmutable $instant): DateTimeImmutable
    {
        return new DateTimeImmutable($instant->format('Y-m-d'), new DateTimeZone('UTC'));
    }

    /**
     * The days from one day to another, negative when the second comes first.
     */
    public static function between(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return (int) self::of($from)->diff(self::of($to))->format('%r%a');
    }
}
