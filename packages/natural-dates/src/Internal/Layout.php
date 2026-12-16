<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use DateTimeImmutable;
use Phil\NaturalDates\Precision;
use Phil\NaturalDates\Reading;
use Phil\NaturalDates\Season;

/**
 * How a reading is said, whatever the language: a moment, a day, part of a day, a run of days, two moments, a week,
 * a month, a season or a year; the year is said when it is not the reference's.
 *
 * @internal
 */
final readonly class Layout
{
    public const string MOMENT = 'moment';

    public const string DAY = 'day';

    public const string DAY_PART = 'day-part';

    public const string DAYS = 'days';

    public const string MOMENTS = 'moments';

    public const string WEEK = 'week';

    public const string MONTH = 'month';

    public const string SEASON = 'season';

    public const string YEAR = 'year';

    /**
     * @param DateTimeImmutable $to     the last day of a run of days, otherwise the end of the reading
     * @param Season            $season the season a season starts, meaningless for any other shape
     */
    private function __construct(
        public string $shape,
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
        public bool $showsYear,
        public Season $season = Season::Spring,
    ) {
    }

    public static function of(Reading $reading): self
    {
        $start = $reading->start;
        $end = $reading->end;
        $showsYear = $start->format('Y') !== $reading->reference->format('Y')
            || Calendar::addDays(Calendar::dayOf($end), -1)->format('Y') !== $reading->reference->format('Y');

        $season = Season::startingIn(Calendar::month($start));

        if (!$reading->isInterval) {
            $shape = match ($reading->precision) {
                Precision::Minute => self::MOMENT,
                Precision::Week => self::WEEK,
                Precision::Month => self::MONTH,
                Precision::Season => $season instanceof Season ? self::SEASON : null,
                Precision::Year => self::YEAR,
                default => null,
            };

            if (null !== $shape) {
                return new self($shape, $start, $end, $showsYear, $season ?? Season::Spring);
            }
        }

        if (self::isMidnight($start) && self::isMidnight($end)) {
            $last = Calendar::addDays($end, -1);

            return $last->format('Y-m-d') === $start->format('Y-m-d')
                ? new self(self::DAY, $start, $end, $showsYear)
                : new self(self::DAYS, $start, $last, $showsYear);
        }

        return $end <= Calendar::addDays(Calendar::dayOf($start), 1)
            ? new self(self::DAY_PART, $start, $end, $showsYear)
            : new self(self::MOMENTS, $start, $end, $showsYear);
    }

    /**
     * Whether a moment falls at midnight: at the end of a reading, it closes the day before it.
     */
    public static function isMidnight(DateTimeImmutable $moment): bool
    {
        return '00:00:00' === $moment->format('H:i:s');
    }
}
