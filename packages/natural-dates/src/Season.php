<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

/**
 * A meteorological season of the northern hemisphere: three whole months, winter starting in December of the year
 * before the one it is named after.
 */
enum Season: string
{
    case Spring = 'spring';
    case Summer = 'summer';
    case Autumn = 'autumn';
    case Winter = 'winter';

    public static function startingIn(int $month): ?self
    {
        return match ($month) {
            3 => self::Spring,
            6 => self::Summer,
            9 => self::Autumn,
            12 => self::Winter,
            default => null,
        };
    }

    /**
     * The year and month the season starts, for the season named after $year.
     *
     * @return array{int, int}
     */
    public function start(int $year): array
    {
        return match ($this) {
            self::Spring => [$year, 3],
            self::Summer => [$year, 6],
            self::Autumn => [$year, 9],
            self::Winter => [$year - 1, 12],
        };
    }
}
