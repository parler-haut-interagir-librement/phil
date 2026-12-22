<?php

declare(strict_types=1);

namespace Phil\SearchBundle\Domain\ValueObject;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * A day as a person lives it, in their time zone: "today" for a reader in Montréal is still Saturday when the server
 * is already on Sunday.
 *
 * A calendar date — an event on Saturday — is filtered by `date()`, the same everywhere. An instant — a post published
 * Saturday at 22:00 in Montréal — is indexed by its quarter of an hour in UTC, `quarterOf()`, and found by the quarters
 * the person's day covers, `quarters()`: 92 to 100 values with summer time, each of the time zones in use starting on a
 * quarter of an hour. Both are filters any of whose values a document may have.
 */
final readonly class Day
{
    private const string QUARTER = 'Y-m-d\TH:i\Z';

    private function __construct(
        private DateTimeImmutable $start,
        private DateTimeImmutable $end,
    ) {
    }

    /**
     * The day it is at this instant in this time zone, as `$clock->now()` gives the instant.
     */
    public static function at(DateTimeInterface $now, DateTimeZone $zone): self
    {
        $local = DateTimeImmutable::createFromInterface($now)->setTimezone($zone);

        // A midnight that summer time skips is the first instant that exists after it, at either end of the day.
        return new self($local->modify('today'), $local->modify('tomorrow'));
    }

    /**
     * The calendar date of the day, `2026-12-19`: the value of a field holding dates.
     */
    public function date(): string
    {
        return $this->start->format('Y-m-d');
    }

    /**
     * The quarters of an hour in UTC the day covers, from its first: the values of a field holding `quarterOf()` the
     * instant of each document.
     *
     * @return list<string>
     */
    public function quarters(): array
    {
        $utc = new DateTimeZone('UTC');
        $quarter = $this->start->setTimezone($utc);
        $end = $this->end->setTimezone($utc);
        $quarters = [];

        while ($quarter < $end) {
            $quarters[] = $quarter->format(self::QUARTER);
            $quarter = $quarter->add(new DateInterval('PT15M'));
        }

        return $quarters;
    }

    /**
     * The quarter of an hour in UTC an instant falls in, `2026-12-20T03:00Z`: what a provider indexes for a timestamp.
     */
    public static function quarterOf(DateTimeInterface $instant): string
    {
        $seconds = $instant->getTimestamp();

        // Rounded down before 1970 too, where `%` is negative.
        return gmdate(self::QUARTER, $seconds - ((($seconds % 900) + 900) % 900));
    }
}
