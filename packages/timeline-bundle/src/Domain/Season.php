<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain;

/**
 * A season of a year, by its code in EDTF (ISO 8601-2): 21 to 24, the northern hemisphere's here, and 29 to 32, the
 * southern hemisphere's.
 *
 * Each covers the quarter of the year closest to the astronomical season, so that a season never leaves the year it
 * is written with: the northern winter of 2001 is from January to March 2001.
 */
enum Season: int
{
    case Spring = 21;
    case Summer = 22;
    case Autumn = 23;
    case Winter = 24;
    case SouthernSpring = 29;
    case SouthernSummer = 30;
    case SouthernAutumn = 31;
    case SouthernWinter = 32;

    /**
     * The northern season of a month, from 1 to 12.
     */
    public static function ofMonth(int $month): self
    {
        return match (intdiv($month - 1, 3)) {
            0 => self::Winter,
            1 => self::Spring,
            2 => self::Summer,
            default => self::Autumn,
        };
    }

    /**
     * The first of its three months, from 1 to 10.
     */
    public function firstMonth(): int
    {
        return match ($this) {
            self::Winter, self::SouthernSummer => 1,
            self::Spring, self::SouthernAutumn => 4,
            self::Summer, self::SouthernWinter => 7,
            self::Autumn, self::SouthernSpring => 10,
        };
    }

    /**
     * What it is called in either hemisphere: `spring`, `summer`, `autumn` or `winter`, fit for a translation key.
     */
    public function label(): string
    {
        return match ($this) {
            self::Spring, self::SouthernSpring => 'spring',
            self::Summer, self::SouthernSummer => 'summer',
            self::Autumn, self::SouthernAutumn => 'autumn',
            self::Winter, self::SouthernWinter => 'winter',
        };
    }
}
