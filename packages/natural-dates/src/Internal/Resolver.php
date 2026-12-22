<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use DateInterval;
use DateTimeImmutable;
use Phil\NaturalDates\Exception\Problem;
use Phil\NaturalDates\Exception\UnreadableDate;
use Phil\NaturalDates\Precision;
use Phil\NaturalDates\Preference;
use Phil\NaturalDates\ReadingContext;
use Phil\NaturalDates\Season;
use Phil\NaturalDates\Unit;
use Phil\NaturalDates\WordKind;

/**
 * Places the parts of a date on the calendar of the reading's timezone, from its reference moment, leaning to the
 * future or the past where the text leaves it open.
 *
 * @internal
 */
final class Resolver
{
    public static function resolve(Expression $expression, ReadingContext $context): Span
    {
        $span = self::span($expression, $context);

        foreach ([$span->start, $span->end] as $bound) {
            if (Calendar::year($bound) < 1000 || Calendar::year($bound) > 9999) {
                throw new UnreadableDate(Problem::OutOfRange);
            }
        }

        return $span;
    }

    private static function span(Expression $expression, ReadingContext $context): Span
    {
        $offset = $expression->offset;

        if (null !== $offset) {
            self::alone($expression, 'offset', 'time', 'partOfDay');

            return self::offset($expression, $offset[1], $offset[0], $context);
        }

        if ($expression->now) {
            self::alone($expression, 'now');
            $moment = self::minute($context->reference);

            return new Span($moment, $moment->add(new DateInterval('PT1M')), Precision::Minute);
        }

        $period = $expression->period;

        if ($period instanceof Unit) {
            self::withoutTime($expression);
            self::alone($expression, 'period');

            return self::period($period, $expression->periodRelation, $context);
        }

        $season = $expression->season;

        if ($season instanceof Season) {
            self::withoutTime($expression);
            self::alone($expression, 'season', 'year');

            return self::season($season, $expression->year, $context);
        }

        $month = $expression->month;

        if (null !== $month && null === $expression->day && null === $expression->date) {
            self::withoutTime($expression);
            self::alone($expression, 'month', 'year', 'monthPart');

            return self::month($month, $expression->year, $expression->monthPart, $context);
        }

        if ($expression->monthPart instanceof WordKind) {
            throw new UnreadableDate(Problem::Contradiction);
        }

        $year = $expression->year;

        if (null !== $year && !$expression->hasDay() && null === $month) {
            self::withoutTime($expression);
            self::alone($expression, 'year');

            return new Span(Calendar::day($year, 1, 1, $context->timezone), Calendar::day($year + 1, 1, 1, $context->timezone), Precision::Year);
        }

        $day = self::day($expression, $context);

        if (!$day instanceof DateTimeImmutable) {
            if ($expression->weekOf || (null === $expression->time && null === $expression->partOfDay)) {
                throw new UnreadableDate(Problem::NoDate);
            }

            return self::today($expression, $context);
        }

        if ($expression->weekOf) {
            self::withoutTime($expression);
            $monday = Calendar::monday($day);

            return new Span($monday, Calendar::addDays($monday, 7), Precision::Week);
        }

        return self::on($day, $expression);
    }

    /**
     * Refuses any part beside the ones allowed: "next week" with a day, a season with a weekday.
     */
    private static function alone(Expression $expression, string ...$allowed): void
    {
        $parts = [
            'date' => null !== $expression->date,
            'year' => null !== $expression->year,
            'month' => null !== $expression->month,
            'day' => null !== $expression->day,
            'weekday' => null !== $expression->weekday,
            'dayOffset' => null !== $expression->dayOffset,
            'time' => null !== $expression->time,
            'partOfDay' => null !== $expression->partOfDay,
            'monthPart' => $expression->monthPart instanceof WordKind,
            'weekOf' => $expression->weekOf,
            'offset' => null !== $expression->offset,
            'period' => $expression->period instanceof Unit,
            'season' => $expression->season instanceof Season,
            'now' => $expression->now,
        ];

        if ([] !== array_diff(array_keys(array_filter($parts)), $allowed)) {
            throw new UnreadableDate(Problem::Contradiction);
        }
    }

    private static function minute(DateTimeImmutable $moment): DateTimeImmutable
    {
        return $moment->setTime(Calendar::hour($moment), Calendar::minute($moment));
    }

    private static function withoutTime(Expression $expression): void
    {
        if (null !== $expression->time || null !== $expression->partOfDay) {
            throw new UnreadableDate(Problem::TimeWithoutDay);
        }
    }

    private static function offset(Expression $expression, Unit $unit, int $amount, ReadingContext $context): Span
    {
        $reference = $context->reference;

        if (Unit::Minute === $unit || Unit::Hour === $unit) {
            if (null !== $expression->time || null !== $expression->partOfDay) {
                throw new UnreadableDate(Problem::Contradiction);
            }

            // Elapsed time: "in 24 hours" is 11 a.m. the day the clocks go forward.
            $minutes = $amount * (Unit::Hour === $unit ? 60 : 1);
            $moment = $reference->setTimestamp(self::minute($reference)->getTimestamp() + 60 * $minutes);

            return new Span($moment, $moment->add(new DateInterval('PT1M')), Precision::Minute);
        }

        $today = Calendar::dayOf($reference);
        $months = match ($unit) {
            Unit::Month => $amount,
            Unit::Year => 12 * $amount,
            default => null,
        };

        if (null === $months) {
            return self::on(Calendar::addDays($today, Unit::Week === $unit ? 7 * $amount : $amount), $expression);
        }

        $month = Calendar::addMonths($today, $months);

        return self::on(Calendar::addDays($month, min(Calendar::dayOfMonth($today), Calendar::daysInMonth($month)) - 1), $expression);
    }

    private static function period(Unit $unit, int $relation, ReadingContext $context): Span
    {
        $today = Calendar::dayOf($context->reference);

        return match ($unit) {
            Unit::Week => new Span(
                $start = Calendar::addDays(Calendar::monday($today), 7 * $relation),
                Calendar::addDays($start, 7),
                Precision::Week,
            ),
            Unit::Weekend => new Span(
                $start = Calendar::addDays(Calendar::monday($today), 5 + 7 * $relation),
                Calendar::addDays($start, 2),
                Precision::Days,
            ),
            Unit::Month => new Span(
                $start = Calendar::addMonths($today, $relation),
                Calendar::addMonths($start, 1),
                Precision::Month,
            ),
            default => new Span(
                Calendar::day(Calendar::year($today) + $relation, 1, 1, $context->timezone),
                Calendar::day(Calendar::year($today) + $relation + 1, 1, 1, $context->timezone),
                Precision::Year,
            ),
        };
    }

    /**
     * The season named after a year; without one, the season under way or the next one, or the last one begun.
     */
    private static function season(Season $season, ?int $year, ReadingContext $context): Span
    {
        $spanOf = static function (int $year) use ($season, $context): Span {
            [$startYear, $startMonth] = $season->start($year);
            $start = Calendar::day($startYear, $startMonth, 1, $context->timezone);

            return new Span($start, Calendar::addMonths($start, 3), Precision::Season);
        };

        if (null !== $year) {
            return $spanOf($year);
        }

        $current = Calendar::year($context->reference);

        if (Preference::Future === $context->preference) {
            $span = $spanOf($current);

            return $span->end > $context->reference ? $span : $spanOf($current + 1);
        }

        $span = $spanOf($current + 1);

        return $span->start <= $context->reference ? $span : $spanOf($current);
    }

    private static function month(int $month, ?int $year, ?WordKind $part, ReadingContext $context): Span
    {
        $current = Calendar::month($context->reference);
        $year ??= Calendar::year($context->reference) + match (true) {
            Preference::Future === $context->preference && $month < $current => 1,
            Preference::Past === $context->preference && $month > $current => -1,
            default => 0,
        };
        $start = Calendar::day($year, $month, 1, $context->timezone);

        return match ($part) {
            null => new Span($start, Calendar::addMonths($start, 1), Precision::Month),
            WordKind::Early => new Span($start, Calendar::addDays($start, 10), Precision::Days),
            WordKind::Mid => new Span(Calendar::addDays($start, 10), Calendar::addDays($start, 20), Precision::Days),
            default => new Span(Calendar::addDays($start, 20), Calendar::addMonths($start, 1), Precision::Days),
        };
    }

    /**
     * The day the text names, or null when it names only a time or a part of the day.
     */
    private static function day(Expression $expression, ReadingContext $context): ?DateTimeImmutable
    {
        $named = \count(array_filter([$expression->date, $expression->dayOffset, $expression->day], static fn (?int $part): bool => null !== $part));

        if ($named > 1 || (null !== $expression->year && null === $expression->month && null !== $expression->day)) {
            throw new UnreadableDate(Problem::Contradiction);
        }

        $today = Calendar::dayOf($context->reference);
        $day = match (true) {
            null !== $expression->date => self::isoDate($expression->date, $context),
            null !== $expression->dayOffset => Calendar::addDays($today, $expression->dayOffset),
            null !== $expression->day && null !== $expression->month => self::dayOfMonth($expression->day, $expression->month, $expression->year, $context),
            null !== $expression->day => self::dayOfAnyMonth($expression->day, $context),
            default => null,
        };

        if (null === $expression->weekday) {
            return $day;
        }

        if ($day instanceof DateTimeImmutable) {
            if (null !== $expression->weekdayRelation && 0 !== $expression->weekdayRelation) {
                throw new UnreadableDate(Problem::Contradiction);
            }

            if (Calendar::weekday($day) !== $expression->weekday) {
                throw new UnreadableDate(Problem::WeekdayMismatch);
            }

            return $day;
        }

        $ahead = ($expression->weekday - Calendar::weekday($today) + 7) % 7;
        $behind = (7 - $ahead) % 7;

        return Calendar::addDays($today, match ($expression->weekdayRelation) {
            1 => 0 === $ahead ? 7 : $ahead,
            -1 => 0 === $behind ? -7 : -$behind,
            default => Preference::Future === $context->preference ? $ahead : -$behind,
        });
    }

    private static function isoDate(int $date, ReadingContext $context): DateTimeImmutable
    {
        [$year, $month, $day] = [intdiv($date, 10_000), intdiv($date, 100) % 100, $date % 100];

        if (!checkdate($month, $day, $year)) {
            throw new UnreadableDate(Problem::NoSuchDate, \sprintf('%04d-%02d-%02d', $year, $month, $day));
        }

        return Calendar::day($year, $month, $day, $context->timezone);
    }

    /**
     * The day of a month in the year named, or the next one (or last one) that has it: 29 February waits for a leap
     * year.
     */
    private static function dayOfMonth(int $day, int $month, ?int $year, ReadingContext $context): DateTimeImmutable
    {
        if (null !== $year) {
            if (!checkdate($month, $day, $year)) {
                throw new UnreadableDate(Problem::NoSuchDate, \sprintf('%04d-%02d-%02d', $year, $month, $day));
            }

            return Calendar::day($year, $month, $day, $context->timezone);
        }

        $future = Preference::Future === $context->preference;
        $today = [Calendar::month($context->reference), Calendar::dayOfMonth($context->reference)];
        $year = Calendar::year($context->reference) + match (true) {
            $future && [$month, $day] < $today => 1,
            !$future && [$month, $day] > $today => -1,
            default => 0,
        };

        // 2000 is a leap year: a day it lacks is in no year.
        if (!checkdate($month, $day, 2000)) {
            throw new UnreadableDate(Problem::NoSuchDate, \sprintf('%02d-%02d', $month, $day));
        }

        while (!checkdate($month, $day, $year)) {
            $year += $future ? 1 : -1;
        }

        return Calendar::day($year, $month, $day, $context->timezone);
    }

    /**
     * A day of the month without its month: this month's, or the next (or last) month that has it.
     */
    private static function dayOfAnyMonth(int $day, ReadingContext $context): DateTimeImmutable
    {
        $future = Preference::Future === $context->preference;
        $today = Calendar::dayOfMonth($context->reference);
        $month = Calendar::addMonths(Calendar::dayOf($context->reference), match (true) {
            $future && $day < $today => 1,
            !$future && $day > $today => -1,
            default => 0,
        });

        while (!checkdate(Calendar::month($month), $day, Calendar::year($month))) {
            $month = Calendar::addMonths($month, $future ? 1 : -1);
        }

        return Calendar::addDays($month, $day - 1);
    }

    /**
     * A time or a part of the day without a day: today's, or the next (or last) one.
     */
    private static function today(Expression $expression, ReadingContext $context): Span
    {
        $reference = $context->reference;
        $future = Preference::Future === $context->preference;
        $span = self::on(Calendar::dayOf($reference), $expression);

        if ($future && $span->end <= $reference) {
            return self::on(Calendar::addDays(Calendar::dayOf($reference), 1), $expression);
        }

        if (!$future && $span->start > $reference) {
            return self::on(Calendar::addDays(Calendar::dayOf($reference), -1), $expression);
        }

        return $span;
    }

    /**
     * The day itself, its part named, or the time on it; a time within the part named, "tomorrow morning at 9".
     */
    private static function on(DateTimeImmutable $day, Expression $expression): Span
    {
        $part = $expression->partOfDay;

        if (null !== $expression->time) {
            if (null !== $part && ($expression->time < $part[0] * 60 || $expression->time >= $part[1] * 60)) {
                throw new UnreadableDate(Problem::Contradiction);
            }

            $moment = Calendar::at($day, $expression->time)
                ?? throw new UnreadableDate(Problem::NoSuchTime, \sprintf('%s %02d:%02d', $day->format('Y-m-d'), intdiv($expression->time, 60), $expression->time % 60));

            return new Span($moment, $moment->add(new DateInterval('PT1M')), Precision::Minute);
        }

        if (null !== $part) {
            return new Span(
                $day->setTime($part[0], 0),
                $day->setTime($part[1], 0),
                Precision::PartOfDay,
            );
        }

        return new Span($day, Calendar::addDays($day, 1), Precision::Day);
    }
}
