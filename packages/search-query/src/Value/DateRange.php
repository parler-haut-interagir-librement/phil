<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Value;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Reading\Pattern;

/**
 * The days from one to another, both included, written `2026-12-24`. A day, a month and a year are ranges too.
 *
 * These are days of the calendar, the same everywhere. To compare them with an instant, `startsAt()` and `endsBefore()`
 * give those of the person's time zone.
 */
final readonly class DateRange implements FilterValue
{
    private function __construct(
        public ?string $from,
        public ?string $to,
    ) {
        foreach ([$from, $to] as $day) {
            if (null !== $day && !self::isDay($day)) {
                throw InvalidClause::because(\sprintf('A day is written as 2026-12-24; "%s" is not one.', $day));
            }
        }

        if (null !== $from && null !== $to && $from > $to) {
            throw InvalidClause::because('A range of days ends after it starts.');
        }
    }

    public static function on(string $day): self
    {
        return new self($day, $day);
    }

    public static function between(string $from, string $to): self
    {
        return new self($from, $to);
    }

    public static function since(string $from): self
    {
        return new self($from, null);
    }

    public static function until(string $to): self
    {
        return new self(null, $to);
    }

    /**
     * The first instant of the first day in this time zone, `null` when the range has no start. A midnight that summer
     * time skips is the first instant that exists after it.
     */
    public function startsAt(DateTimeZone $zone): ?DateTimeImmutable
    {
        return null === $this->from ? null : new DateTimeImmutable($this->from, $zone);
    }

    /**
     * The first instant after the last day in this time zone, itself out of the range; `null` when it has no end.
     */
    public function endsBefore(DateTimeZone $zone): ?DateTimeImmutable
    {
        return null === $this->to ? null : new DateTimeImmutable($this->to, $zone)->modify('tomorrow');
    }

    /**
     * Whether a day, written `2026-12-24`, is in the range.
     */
    public function contains(string $day): bool
    {
        return self::isDay($day) && (null === $this->from || $day >= $this->from) && (null === $this->to || $day <= $this->to);
    }

    public function write(): string
    {
        return match (true) {
            null === $this->from => '<='.$this->to,
            null === $this->to => '>='.$this->from,
            $this->from === $this->to => $this->from,
            default => $this->from.'..'.$this->to,
        };
    }

    /**
     * @internal
     */
    public static function isDay(string $day): bool
    {
        $parts = Pattern::match('/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})$/D', $day);

        return null !== $parts && checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year']);
    }
}
