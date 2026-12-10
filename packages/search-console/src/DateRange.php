<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\SearchConsole\Exception\InvalidQuery;

/**
 * The days a report counts, both included, as Google counts them: in the time of the Pacific coast, whatever the time
 * zone of the site. Google keeps sixteen months of figures; an older day gives no row, which is why an application
 * copies them each day.
 */
final readonly class DateRange
{
    /** The time zone of Search Console's days. */
    public const string TIME_ZONE = 'America/Los_Angeles';

    /** The months of figures Google keeps. */
    public const int RETENTION_MONTHS = 16;

    private function __construct(
        public string $start,
        public string $end,
    ) {
    }

    /**
     * Two days written `YYYY-MM-DD`, the first not after the second.
     *
     * @throws InvalidQuery when a day is not one, or the first comes after the second
     */
    public static function of(string $start, string $end): self
    {
        self::day($start);
        self::day($end);

        if ($start > $end) {
            throw new InvalidQuery(\sprintf('A range starts on or before its end: %s comes after %s.', $start, $end));
        }

        return new self($start, $end);
    }

    /**
     * One day.
     *
     * @throws InvalidQuery when the day is not one
     */
    public static function day(string $day): self
    {
        $read = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone(self::TIME_ZONE));

        if (false === $read || $read->format('Y-m-d') !== $day) {
            throw new InvalidQuery(\sprintf('A day is written YYYY-MM-DD, such as 2026-12-05: "%s" is not one.', mb_substr($day, 0, 40)));
        }

        return new self($day, $day);
    }

    /**
     * The days that end on the day before `$now`, Search Console's day: `lastDays(28, $now)` is the range its own
     * reports show by default. The latest days are provisional until Google closes them.
     *
     * @throws InvalidQuery when the count is not between 1 and the days Google keeps
     */
    public static function lastDays(int $days, DateTimeInterface $now): self
    {
        if ($days < 1 || $days > 500) {
            throw new InvalidQuery(\sprintf('A range counts from 1 to 500 days, %d given.', $days));
        }

        $yesterday = DateTimeImmutable::createFromInterface($now)->setTimezone(new DateTimeZone(self::TIME_ZONE))->modify('-1 day');

        return new self($yesterday->modify(\sprintf('-%d days', $days - 1))->format('Y-m-d'), $yesterday->format('Y-m-d'));
    }

    /**
     * Whether a day, written `YYYY-MM-DD`, is in the range.
     */
    public function includes(string $day): bool
    {
        return $day >= $this->start && $day <= $this->end;
    }
}
