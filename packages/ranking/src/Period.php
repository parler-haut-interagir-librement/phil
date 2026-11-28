<?php

declare(strict_types=1);

namespace Phil\Ranking;

use DateTimeImmutable;

/**
 * How far back a list reaches, counted from now: an entry published within the period is kept. A month is thirty days
 * and a year 365, so that a period never depends on the calendar.
 */
enum Period: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
    case All = 'all';

    /**
     * The length of the period in seconds, or null when it reaches back without limit.
     */
    public function seconds(): ?int
    {
        return match ($this) {
            self::Hour => 3_600,
            self::Day => 86_400,
            self::Week => 604_800,
            self::Month => 2_592_000,
            self::Year => 31_536_000,
            self::All => null,
        };
    }

    /**
     * The earliest publication the period keeps, counted back from now, or null when it keeps every entry. An
     * application reads it to narrow its query before sorting.
     */
    public function since(DateTimeImmutable $now): ?DateTimeImmutable
    {
        $seconds = $this->seconds();

        return null === $seconds ? null : $now->setTimestamp($now->getTimestamp() - $seconds);
    }
}
