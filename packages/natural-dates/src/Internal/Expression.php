<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use Phil\NaturalDates\Exception\Problem;
use Phil\NaturalDates\Exception\UnreadableDate;
use Phil\NaturalDates\Season;
use Phil\NaturalDates\Unit;
use Phil\NaturalDates\WordKind;

/**
 * The parts of a date a text names, each at most once, before they are placed on the calendar.
 *
 * @internal
 */
final class Expression
{
    /** Year * 10 000 + month * 100 + day, as an ISO 8601 date names it. */
    public ?int $date = null;

    public ?int $year = null;

    public ?int $month = null;

    public ?int $day = null;

    /** 1 for Monday, 7 for Sunday. */
    public ?int $weekday = null;

    /** -1 for "last", 0 for "this", 1 for "next", null when the weekday is bare. */
    public ?int $weekdayRelation = null;

    public ?int $dayOffset = null;

    public bool $now = false;

    /** Minutes since midnight. */
    public ?int $time = null;

    /** @var array{int, int}|null from and until, in hours */
    public ?array $partOfDay = null;

    public ?Unit $period = null;

    public int $periodRelation = 0;

    public ?Season $season = null;

    /** Early, Mid or Late in the month. */
    public ?WordKind $monthPart = null;

    /** @var array{int, Unit}|null the amount, below zero in the past, and its unit */
    public ?array $offset = null;

    public bool $weekOf = false;

    /**
     * Refuses a part named twice: "tomorrow Friday at 7 pm at 8 pm" is two readings, not one.
     */
    public static function free(mixed $part, Token $token): void
    {
        if (null !== $part && false !== $part) {
            throw new UnreadableDate(Problem::Contradiction, $token->text);
        }
    }

    public function hasDay(): bool
    {
        return null !== $this->date || null !== $this->dayOffset || null !== $this->day || null !== $this->weekday;
    }

    public function hasDate(): bool
    {
        return $this->hasDay() || null !== $this->month || null !== $this->year || $this->season instanceof Season
            || $this->period instanceof Unit || null !== $this->offset || $this->now;
    }

    /**
     * Whether it is named from today, as "tomorrow" or "next Friday" is, rather than from the calendar.
     */
    public function isRelative(): bool
    {
        return null !== $this->dayOffset || null !== $this->offset || $this->period instanceof Unit || $this->now
            || (null !== $this->weekdayRelation && 0 !== $this->weekdayRelation);
    }

    /**
     * Adds the parts the prefix of an interval names to one of its sides: "samedi" to "de 13 h" and to "à 17 h".
     */
    public function absorb(self $prefix, Token $token): void
    {
        $this->date = $this->merge($this->date, $prefix->date, $token);
        $this->year = $this->merge($this->year, $prefix->year, $token);
        $this->month = $this->merge($this->month, $prefix->month, $token);
        $this->day = $this->merge($this->day, $prefix->day, $token);
        $this->dayOffset = $this->merge($this->dayOffset, $prefix->dayOffset, $token);
        $this->time = $this->merge($this->time, $prefix->time, $token);
        $this->partOfDay = $this->merge($this->partOfDay, $prefix->partOfDay, $token);
        $this->season = $this->merge($this->season, $prefix->season, $token);
        $this->monthPart = $this->merge($this->monthPart, $prefix->monthPart, $token);

        if (null !== $prefix->weekday) {
            self::free($this->weekday, $token);
            $this->weekday = $prefix->weekday;
            $this->weekdayRelation = $prefix->weekdayRelation;
        }

        if ($prefix->now) {
            self::free($this->now, $token);
            $this->now = true;
        }

        if ($prefix->weekOf) {
            self::free($this->weekOf, $token);
            $this->weekOf = true;
        }

        if ($prefix->period instanceof Unit) {
            self::free($this->period, $token);
            $this->period = $prefix->period;
            $this->periodRelation = $prefix->periodRelation;
        }

        $this->offset = $this->merge($this->offset, $prefix->offset, $token);
    }

    /**
     * Takes the day of the other side when this side names only a time: "à 17 h" in "samedi de 13 h à 17 h".
     */
    public function borrowDay(self $other): void
    {
        $this->date = $other->date;
        $this->year = $other->year;
        $this->month = $other->month;
        $this->day = $other->day;
        $this->weekday = $other->weekday;
        $this->weekdayRelation = $other->weekdayRelation;
        $this->dayOffset = $other->dayOffset;
    }

    /**
     * Takes, for the start of an interval, the month and year its end names and the start leaves out: "du 14 au 16
     * novembre"; a month later than the end's falls in the year before it, "du 30 décembre au 2 janvier 2027".
     */
    public function completeFrom(self $end): void
    {
        if (null !== $this->day && null === $this->month) {
            $this->month = $end->month;
        }

        if (null !== $this->month && null === $this->year && null !== $end->year && null !== $end->month) {
            $this->year = $end->year - ($this->month > $end->month ? 1 : 0);
        }
    }

    /**
     * @template T
     *
     * @param T|null $mine
     * @param T|null $theirs
     *
     * @return T|null
     */
    private function merge(mixed $mine, mixed $theirs, Token $token): mixed
    {
        if (null === $theirs) {
            return $mine;
        }

        self::free($mine, $token);

        return $theirs;
    }
}
