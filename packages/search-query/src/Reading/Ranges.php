<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Value\DateRange;
use Phil\SearchQuery\Value\NumberRange;

/**
 * Ranges of numbers and of days: `5`, `>5`, `>=5`, `5..10`, `5..` and `..10`.
 *
 * @internal
 */
final readonly class Ranges
{
    private const string COMPARED = '/^(>=|<=|>|<|=|)(.*)$/Dsu';

    private const array RELATIVE_DAYS = [
        'yesterday' => -1,
        'hier' => -1,
        'today' => 0,
        "aujourd'hui" => 0,
        'tomorrow' => 1,
        'demain' => 1,
    ];

    private function __construct()
    {
    }

    public static function numbers(string $typed): NumberRange|ProblemKind
    {
        if (str_contains($typed, '..')) {
            return self::numbersBetween($typed);
        }

        preg_match(self::COMPARED, $typed, $match);
        $number = self::number($match[2] ?? '');

        if (null === $number) {
            return ProblemKind::NotANumber;
        }

        return match ($match[1] ?? '') {
            '>' => NumberRange::moreThan($number),
            '>=' => NumberRange::atLeast($number),
            '<' => NumberRange::lessThan($number),
            '<=' => NumberRange::atMost($number),
            default => NumberRange::exactly($number),
        };
    }

    /**
     * @param ?DateTimeInterface $now the present instant in the person's time zone; without it, `today` is no date
     */
    public static function days(string $typed, ?DateTimeInterface $now): DateRange|ProblemKind
    {
        if (str_contains($typed, '..')) {
            return self::daysBetween($typed, $now);
        }

        preg_match(self::COMPARED, $typed, $match);
        $period = self::period($match[2] ?? '', $now);

        if (null === $period) {
            return ProblemKind::NotADate;
        }

        [$first, $last] = $period;
        // The day after a period, or before it, may be out of the years that can be written.
        $after = self::neighbour($last, 1);
        $before = self::neighbour($first, -1);

        return match ($match[1] ?? '') {
            '>' => null === $after ? ProblemKind::NotADate : DateRange::since($after),
            '>=' => DateRange::since($first),
            '<' => null === $before ? ProblemKind::NotADate : DateRange::until($before),
            '<=' => DateRange::until($last),
            default => DateRange::between($first, $last),
        };
    }

    private static function numbersBetween(string $typed): NumberRange|ProblemKind
    {
        [$start, $end] = explode('..', $typed, 2);
        $min = self::number($start);
        $max = self::number($end);

        return match (true) {
            null === $min && ('' !== $start || null === $max) => ProblemKind::NotANumber,
            null === $max && '' !== $end => ProblemKind::NotANumber,
            null === $min => NumberRange::atMost($max),
            null === $max => NumberRange::atLeast($min),
            $min > $max => ProblemKind::ReversedRange,
            default => NumberRange::between($min, $max),
        };
    }

    private static function daysBetween(string $typed, ?DateTimeInterface $now): DateRange|ProblemKind
    {
        [$start, $end] = explode('..', $typed, 2);
        $from = self::period($start, $now)[0] ?? null;
        $to = self::period($end, $now)[1] ?? null;

        return match (true) {
            null === $from && ('' !== $start || null === $to) => ProblemKind::NotADate,
            null === $to && '' !== $end => ProblemKind::NotADate,
            null === $from => DateRange::until($to),
            null === $to => DateRange::since($from),
            $from > $to => ProblemKind::ReversedRange,
            default => DateRange::between($from, $to),
        };
    }

    private static function number(string $typed): int|float|null
    {
        if (1 !== preg_match('/^-?\d{1,15}(\.\d{1,6})?$/D', $typed)) {
            return null;
        }

        $number = str_contains($typed, '.') ? (float) $typed : (int) $typed;

        return NumberRange::isWritable($number) ? $number : null;
    }

    /**
     * The first and the last day of a typed day, month or year.
     *
     * @return array{string, string}|null
     */
    private static function period(string $typed, ?DateTimeInterface $now): ?array
    {
        $relative = self::RELATIVE_DAYS[Plain::fold($typed)] ?? null;

        if (null !== $relative) {
            $day = null === $now ? null : self::neighbour($now->format('Y-m-d'), $relative);

            return null === $day ? null : [$day, $day];
        }

        if (1 !== preg_match('/^\d{4}(-\d{2})?(-\d{2})?$/D', $typed)) {
            return null;
        }

        $first = match (\strlen($typed)) {
            4 => $typed.'-01-01',
            7 => $typed.'-01',
            default => $typed,
        };

        if (!DateRange::isDay($first)) {
            return null;
        }

        return [$first, match (\strlen($typed)) {
            4 => $typed.'-12-31',
            7 => new DateTimeImmutable($first, new DateTimeZone('UTC'))->format('Y-m-t'),
            default => $typed,
        }];
    }

    /**
     * The day this many days after another, `null` when it cannot be written with four digits.
     */
    private static function neighbour(string $day, int $days): ?string
    {
        if (!DateRange::isDay($day)) {
            return null;
        }

        $date = new DateTimeImmutable($day, new DateTimeZone('UTC'));
        $interval = new DateInterval(\sprintf('P%dD', abs($days)));
        $neighbour = ($days < 0 ? $date->sub($interval) : $date->add($interval))->format('Y-m-d');

        return DateRange::isDay($neighbour) ? $neighbour : null;
    }
}
