<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

use Phil\NaturalDates\Exception\InvalidLanguage;

/**
 * What one word or phrase of a language means: a language maps its words to these, and the reader does the rest.
 */
final readonly class Word
{
    private const int FILLER_ALONE = 1;

    private const int SEPARATES_ALONE = 2;

    private function __construct(
        public WordKind $kind,
        public int $value = 0,
        public int $until = 0,
        public ?Unit $unit = null,
        public ?Season $season = null,
    ) {
    }

    /**
     * @param int $isoDay 1 for Monday, 7 for Sunday
     */
    public static function weekday(int $isoDay): self
    {
        return new self(WordKind::Weekday, self::within($isoDay, 1, 7, 'weekday'));
    }

    public static function month(int $month): self
    {
        return new self(WordKind::Month, self::within($month, 1, 12, 'month'));
    }

    public static function number(int $number): self
    {
        return new self(WordKind::Number, self::within($number, 0, 999_999, 'number'));
    }

    public static function ordinal(int $day): self
    {
        return new self(WordKind::Ordinal, self::within($day, 1, 31, 'ordinal'));
    }

    /**
     * A day named from today: 0 for today, 1 for tomorrow, -1 for yesterday.
     */
    public static function dayOffset(int $days): self
    {
        return new self(WordKind::DayOffset, self::within($days, -7, 7, 'day offset'));
    }

    public static function now(): self
    {
        return new self(WordKind::Now);
    }

    public static function next(): self
    {
        return new self(WordKind::Next);
    }

    public static function last(): self
    {
        return new self(WordKind::Last);
    }

    public static function this(): self
    {
        return new self(WordKind::This);
    }

    public static function unit(Unit $unit): self
    {
        return new self(WordKind::Unit, unit: $unit);
    }

    public static function in(): self
    {
        return new self(WordKind::In);
    }

    public static function ago(): self
    {
        return new self(WordKind::Ago);
    }

    public static function agoBefore(): self
    {
        return new self(WordKind::AgoBefore);
    }

    /**
     * A part of the day, from one hour to another, 24 being the next midnight.
     */
    public static function partOfDay(int $fromHour, int $untilHour): self
    {
        self::within($fromHour, 0, 23, 'part of the day');
        self::within($untilHour, $fromHour + 1, 24, 'part of the day');

        return new self(WordKind::PartOfDay, $fromHour, $untilHour);
    }

    public static function season(Season $season): self
    {
        return new self(WordKind::Season, season: $season);
    }

    public static function early(): self
    {
        return new self(WordKind::Early);
    }

    public static function mid(): self
    {
        return new self(WordKind::Mid);
    }

    public static function late(): self
    {
        return new self(WordKind::Late);
    }

    public static function weekOf(): self
    {
        return new self(WordKind::WeekOf);
    }

    /**
     * @param bool $closedByAt whether the word for "at" closes it too, as "à" closes "de" in "de 13 h à 17 h"
     */
    public static function opener(bool $closedByAt = false): self
    {
        return new self(WordKind::Opener, $closedByAt ? 1 : 0);
    }

    /**
     * @param bool $fillerAlone    whether the word means nothing outside an interval, as "au" in "au printemps"
     * @param bool $separatesAlone whether the word separates the two sides without an opener before them, as "to" in
     *                             "December 30 to January 2"; any other closer without its opener is refused
     */
    public static function closer(bool $fillerAlone = false, bool $separatesAlone = false): self
    {
        return new self(WordKind::Closer, ($fillerAlone ? self::FILLER_ALONE : 0) | ($separatesAlone ? self::SEPARATES_ALONE : 0));
    }

    /**
     * Whether a closer means nothing outside an interval.
     */
    public function isFillerAlone(): bool
    {
        return WordKind::Closer === $this->kind && 0 !== ($this->value & self::FILLER_ALONE);
    }

    /**
     * Whether a closer separates two sides without an opener, or the word is a dash.
     */
    public function separatesAlone(): bool
    {
        return WordKind::Dash === $this->kind || (WordKind::Closer === $this->kind && 0 !== ($this->value & self::SEPARATES_ALONE));
    }

    public static function at(): self
    {
        return new self(WordKind::At);
    }

    public static function time(int $hour, int $minute = 0): self
    {
        return new self(WordKind::Time, self::within($hour, 0, 23, 'hour') * 60 + self::within($minute, 0, 59, 'minute'));
    }

    public static function filler(): self
    {
        return new self(WordKind::Filler);
    }

    /**
     * @internal read by the tokenizer, never named by a language
     */
    public static function date(int $year, int $month, int $day): self
    {
        return new self(WordKind::Date, $year * 10_000 + $month * 100 + $day);
    }

    /**
     * @internal read by the tokenizer, never named by a language
     */
    public static function dash(): self
    {
        return new self(WordKind::Dash);
    }

    private static function within(int $value, int $min, int $max, string $what): int
    {
        if ($value < $min || $value > $max) {
            throw new InvalidLanguage(\sprintf('A %s is from %d to %d, not %d.', $what, $min, $max, $value));
        }

        return $value;
    }
}
