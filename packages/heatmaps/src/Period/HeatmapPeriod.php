<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Period;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Stringable;

/**
 * The period a contribution is counted in, **in UTC**, fixed once at ingestion: an ISO week (`2026-W50`) or a month
 * (`2026-12`). A count only holds a number, not the instants that produced it, so it is never moved to another zone.
 */
final readonly class HeatmapPeriod implements Stringable
{
    private function __construct(
        public PeriodGranularity $granularity,
        public string $value,
        private DateTimeImmutable $start,
    ) {
    }

    public static function of(DateTimeInterface $instant, PeriodGranularity $granularity): self
    {
        $utc = DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone('UTC'));

        return match ($granularity) {
            PeriodGranularity::IsoWeek => self::week((int) $utc->format('o'), (int) $utc->format('W')),
            PeriodGranularity::Month => self::month((int) $utc->format('Y'), (int) $utc->format('n')),
        };
    }

    /**
     * To read back a stored period, in the form of {@see self::toString()}.
     */
    public static function fromString(string $value): self
    {
        if (1 === preg_match('/^(?<year>\d{4})-W(?<week>\d{2})$/D', $value, $parts)) {
            $period = self::week((int) $parts['year'], (int) $parts['week']);
        } elseif (1 === preg_match('/^(?<year>\d{4})-(?<month>\d{2})$/D', $value, $parts)) {
            $period = self::month((int) $parts['year'], (int) $parts['month']);
        } else {
            throw InvalidHeatmapValue::because(\sprintf('"%s" is neither an ISO week (YYYY-Www) nor a month (YYYY-MM).', $value));
        }

        if ($period->value !== $value) {
            throw InvalidHeatmapValue::because(\sprintf('"%s" is not a week or a month of the calendar.', $value));
        }

        return $period;
    }

    private static function week(int $year, int $week): self
    {
        $start = new DateTimeImmutable('today', new DateTimeZone('UTC'))->setISODate($year, $week);

        return new self(PeriodGranularity::IsoWeek, $start->format('o-\WW'), $start);
    }

    private static function month(int $year, int $month): self
    {
        $start = new DateTimeImmutable('today', new DateTimeZone('UTC'))->setDate($year, $month, 1);

        return new self(PeriodGranularity::Month, $start->format('Y-m'), $start);
    }

    /**
     * The first instant of the period, at midnight UTC.
     */
    public function start(): DateTimeImmutable
    {
        return $this->start;
    }

    public function isBefore(self $other): bool
    {
        return $this->start < $other->start;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
