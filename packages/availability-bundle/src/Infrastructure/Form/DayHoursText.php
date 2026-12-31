<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

use Phil\OpeningHours\Exception\OpeningHoursException;
use Phil\OpeningHours\HoursText;
use Phil\OpeningHours\TimeRange;

/**
 * The hours of a day between the text people type, `09:00-12:00, 20:00-02:00`, and the minutes `DateException` takes, past
 * 1440 for the next day.
 */
final class DayHoursText
{
    /**
     * @return list<array{int, int}>
     *
     * @throws OpeningHoursException in English, for developers: a page shows its own message
     */
    public static function parse(string $text): array
    {
        return array_map(
            static fn (TimeRange $range): array => [$range->opens->minutes, $range->closes->minutes + ($range->isOvernight() ? 1440 : 0)],
            HoursText::day($text)->ranges,
        );
    }

    /**
     * @param list<array{int, int}> $hours
     */
    public static function of(array $hours): string
    {
        return implode(', ', array_map(static fn (array $range): string => self::time($range[0]).'-'.self::time($range[1] > 1440 ? $range[1] - 1440 : $range[1]), $hours));
    }

    private static function time(int $minutes): string
    {
        return \sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
