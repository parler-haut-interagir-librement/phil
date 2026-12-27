<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain;

use DateTimeInterface;
use Phil\TimelineBundle\Domain\Exception\InvalidDate;

/**
 * A date known to the century, the decade, the year, the season, the month, the day or the minute, which may be about
 * so, on or before it, or on or after it.
 *
 * Its text is close to EDTF (ISO 8601-2): `1820`, `1820-05`, `1820-05-14`, `1820-05-14T09:30`, `182X` for the 1820s,
 * `18XX` for the years 1800 to 1899, `1820-21` for the spring of 1820 — see {@see Season} for the codes —, a `~` after
 * the date for "about", `..` before it for "on or before", `..` after it for "on or after". Years run from -9999 to
 * 9999 and count as astronomers do: year 0 is 1 BCE, year -1 is 2 BCE. The calendar is the proleptic Gregorian one. A
 * date carries no time zone: it is written as it was lived.
 */
final readonly class FuzzyDate
{
    public const int MIN_YEAR = -9999;

    public const int MAX_YEAR = 9999;

    /** The length of the longest text of a date, `..-9999-12-31T23:59`. */
    public const int MAX_LENGTH = 19;

    private const string PATTERN = '/^(?<before>\.\.)?(?:(?<century>\d{2})XX|(?<decade>\d{3})X|(?<year>-?\d{4})(?:-(?<month>\d{2})(?:-(?<day>\d{2})(?:T(?<hour>\d{2}):(?<minute>\d{2}))?)?)?)(?<circa>~)?(?<after>\.\.)?$/D';

    private const int MINUTES_PER_DAY = 1440;

    /**
     * @param ?int $time the minute of the day, from 0 to 1439, for a date known to the minute
     */
    private function __construct(
        public int $year,
        public ?int $month,
        public ?int $day,
        private ?int $time,
        public Precision $precision,
        public Qualifier $qualifier,
        public ?Season $season = null,
    ) {
    }

    /**
     * Reads a date written in the notation of the class.
     *
     * @throws InvalidDate when the text is not a date of the notation, or names a month or a day that does not exist
     */
    public static function parse(string $text): self
    {
        if (1 !== preg_match(self::PATTERN, $text, $parts, \PREG_UNMATCHED_AS_NULL)) {
            throw InvalidDate::because(\sprintf('"%s" is not a date: write 1820, 1820-21 for the spring, 1820-05, 1820-05-14, 1820-05-14T09:30, 182X or 18XX, with "~" after it or ".." before or after it.', mb_strimwidth($text, 0, 40, '…')));
        }

        $qualifier = self::qualifier(null !== $parts['before'], null !== $parts['circa'], null !== $parts['after']);

        if (null !== $parts['century']) {
            return new self((int) ($parts['century'].'00'), null, null, null, Precision::Century, $qualifier);
        }

        if (null !== $parts['decade']) {
            return new self((int) ($parts['decade'].'0'), null, null, null, Precision::Decade, $qualifier);
        }

        if ('-0000' === $parts['year']) {
            throw InvalidDate::because('Year 0 is written 0000, without a sign.');
        }

        $month = self::number($parts['month']);
        $season = null === $month || null !== $parts['day'] ? null : Season::tryFrom($month);

        if ($season instanceof Season) {
            return self::season((int) $parts['year'], $season, $qualifier);
        }

        return self::of(
            (int) $parts['year'],
            $month,
            self::number($parts['day']),
            self::number($parts['hour']),
            self::number($parts['minute']),
            $qualifier,
        );
    }

    /**
     * A date from its parts: the year alone, the year and the month, the day, or the day with its hour and minute.
     *
     * @throws InvalidDate when a part is missing between two given, or out of its range
     */
    public static function of(int $year, ?int $month = null, ?int $day = null, ?int $hour = null, ?int $minute = null, Qualifier $qualifier = Qualifier::Exact): self
    {
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
            throw InvalidDate::because(\sprintf('A year runs from %d to %d.', self::MIN_YEAR, self::MAX_YEAR));
        }

        if ((null === $hour) !== (null === $minute)) {
            throw InvalidDate::because('An hour comes with its minute.');
        }

        if ((null === $month && null !== $day) || (null === $day && null !== $hour)) {
            throw InvalidDate::because('A day comes with its month, an hour with its day.');
        }

        if (null !== $month && ($month < 1 || $month > 12)) {
            throw InvalidDate::because('A month runs from 1 to 12.');
        }

        if (null !== $month && null !== $day && ($day < 1 || $day > self::daysIn($year, $month))) {
            throw InvalidDate::because(\sprintf('The month %04d-%02d has no day %d.', $year, $month, $day));
        }

        if (null !== $hour && ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59)) {
            throw InvalidDate::because('An hour runs from 0 to 23, a minute from 0 to 59.');
        }

        $precision = match (true) {
            null !== $hour => Precision::Minute,
            null !== $day => Precision::Day,
            null !== $month => Precision::Month,
            default => Precision::Year,
        };

        return new self($year, $month, $day, null === $hour || null === $minute ? null : $hour * 60 + $minute, $precision, $qualifier);
    }

    /**
     * A season of a year.
     *
     * @throws InvalidDate when the year is outside the range of the class
     */
    public static function season(int $year, Season $season, Qualifier $qualifier = Qualifier::Exact): self
    {
        return new self(self::of($year)->year, null, null, null, Precision::Season, $qualifier, $season);
    }

    /**
     * The decade that starts with the year given, rounded down to a multiple of ten: 1827 gives the 1820s.
     *
     * @throws InvalidDate when the year is negative or after 9999
     */
    public static function decade(int $year, Qualifier $qualifier = Qualifier::Exact): self
    {
        self::positive($year);

        return new self($year - $year % 10, null, null, null, Precision::Decade, $qualifier);
    }

    /**
     * The hundred years that start with the year given, rounded down to a multiple of a hundred: 1827 gives 1800 to
     * 1899.
     *
     * @throws InvalidDate when the year is negative or after 9999
     */
    public static function century(int $year, Qualifier $qualifier = Qualifier::Exact): self
    {
        self::positive($year);

        return new self($year - $year % 100, null, null, null, Precision::Century, $qualifier);
    }

    /**
     * The date of a moment, read in the moment's own time zone, to the precision asked; a season is the northern
     * hemisphere's.
     *
     * @throws InvalidDate when the moment's year is outside the range of the class
     */
    public static function fromDateTime(DateTimeInterface $moment, Precision $precision = Precision::Day): self
    {
        $year = (int) $moment->format('Y');

        return match ($precision) {
            Precision::Century => self::century($year),
            Precision::Decade => self::decade($year),
            Precision::Year => self::of($year),
            Precision::Season => self::season($year, Season::ofMonth((int) $moment->format('n'))),
            Precision::Month => self::of($year, (int) $moment->format('n')),
            Precision::Day => self::of($year, (int) $moment->format('n'), (int) $moment->format('j')),
            Precision::Minute => self::of($year, (int) $moment->format('n'), (int) $moment->format('j'), (int) $moment->format('G'), (int) $moment->format('i')),
        };
    }

    public function withQualifier(Qualifier $qualifier): self
    {
        return new self($this->year, $this->month, $this->day, $this->time, $this->precision, $qualifier, $this->season);
    }

    /**
     * The hour of a date known to the minute, from 0 to 23, else null.
     */
    public function hour(): ?int
    {
        return null === $this->time ? null : intdiv($this->time, 60);
    }

    /**
     * The minute of a date known to the minute, from 0 to 59, else null.
     */
    public function minute(): ?int
    {
        return null === $this->time ? null : $this->time % 60;
    }

    /**
     * The text of the date, which {@see parse()} reads back to the same date.
     */
    public function toString(): string
    {
        $core = match ($this->precision) {
            Precision::Century => \sprintf('%02dXX', intdiv($this->year, 100)),
            Precision::Decade => \sprintf('%03dX', intdiv($this->year, 10)),
            default => ($this->year < 0 ? '-' : '').\sprintf('%04d', abs($this->year))
                .($this->season instanceof Season ? \sprintf('-%d', $this->season->value) : '')
                .(null === $this->month ? '' : \sprintf('-%02d', $this->month))
                .(null === $this->day ? '' : \sprintf('-%02d', $this->day))
                .(null === $this->time ? '' : \sprintf('T%02d:%02d', intdiv($this->time, 60), $this->time % 60)),
        };

        return match ($this->qualifier) {
            Qualifier::Exact => $core,
            Qualifier::Circa => $core.'~',
            Qualifier::Before => '..'.$core,
            Qualifier::After => $core.'..',
        };
    }

    /**
     * The date as the attribute `datetime` of an HTML `time` reads it, or null when HTML cannot say it: a season,
     * a decade, a century, or a year before year 1.
     */
    public function machineReadable(): ?string
    {
        if ($this->year < 1 || \in_array($this->precision, [Precision::Century, Precision::Decade, Precision::Season], true)) {
            return null;
        }

        return explode('~', ltrim(rtrim($this->toString(), '.'), '.'))[0];
    }

    /**
     * The first minute the date covers, counted from 1970-01-01 at midnight: negative before.
     */
    public function firstMinute(): int
    {
        $month = $this->season instanceof Season ? $this->season->firstMonth() : $this->month ?? 1;

        return $this->days($this->year, $month, $this->day ?? 1) * self::MINUTES_PER_DAY + ($this->time ?? 0);
    }

    /**
     * The last minute the date covers, counted as {@see firstMinute()} counts.
     */
    public function lastMinute(): int
    {
        if (Precision::Minute === $this->precision) {
            return $this->firstMinute();
        }

        $year = $this->year + match ($this->precision) {
            Precision::Century => 99,
            Precision::Decade => 9,
            default => 0,
        };
        $month = $this->season instanceof Season ? $this->season->firstMonth() + 2 : $this->month ?? 12;

        return ($this->days($year, $month, $this->day ?? self::daysIn($year, $month)) + 1) * self::MINUTES_PER_DAY - 1;
    }

    /**
     * The minute the date sorts at: its first minute, or the minute after its last when it means "on or after".
     */
    public function sortKey(): int
    {
        return Qualifier::After === $this->qualifier ? $this->lastMinute() + 1 : $this->firstMinute();
    }

    /**
     * The order of two dates on a timeline: by the minute each sorts at, then "on or before" first and "on or after"
     * last, then the coarser first, so that "1820" heads the days of 1820.
     *
     * @return int<-1, 1>
     */
    public function compare(self $other): int
    {
        return [$this->sortKey(), Qualifier::Before !== $this->qualifier, Qualifier::After === $this->qualifier, $this->precision->rank()]
            <=> [$other->sortKey(), Qualifier::Before !== $other->qualifier, Qualifier::After === $other->qualifier, $other->precision->rank()];
    }

    public function equals(self $other): bool
    {
        return $this->toString() === $other->toString();
    }

    private static function qualifier(bool $before, bool $circa, bool $after): Qualifier
    {
        if (\count(array_filter([$before, $circa, $after])) > 1) {
            throw InvalidDate::because('A date is about so, on or before, or on or after: one of them at most.');
        }

        return match (true) {
            $before => Qualifier::Before,
            $circa => Qualifier::Circa,
            $after => Qualifier::After,
            default => Qualifier::Exact,
        };
    }

    private static function number(?string $digits): ?int
    {
        return null === $digits ? null : (int) $digits;
    }

    private static function positive(int $year): void
    {
        if ($year < 0 || $year > self::MAX_YEAR) {
            throw InvalidDate::because(\sprintf('A decade or a century starts between year 0 and year %d.', self::MAX_YEAR));
        }
    }

    private static function daysIn(int $year, int $month): int
    {
        $leap = 0 === $year % 4 && (0 !== $year % 100 || 0 === $year % 400);

        return [31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$month - 1];
    }

    /**
     * The days from 1970-01-01 to the date, in the proleptic Gregorian calendar, after Howard Hinnant's
     * `days_from_civil`.
     */
    private function days(int $year, int $month, int $day): int
    {
        $year -= $month <= 2 ? 1 : 0;
        $era = intdiv($year >= 0 ? $year : $year - 399, 400);
        $yearOfEra = $year - $era * 400;
        $dayOfYear = intdiv(153 * ($month + ($month > 2 ? -3 : 9)) + 2, 5) + $day - 1;
        $dayOfEra = $yearOfEra * 365 + intdiv($yearOfEra, 4) - intdiv($yearOfEra, 100) + $dayOfYear;

        return $era * 146097 + $dayOfEra - 719468;
    }
}
