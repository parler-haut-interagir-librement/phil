<?php

declare(strict_types=1);

namespace Phil\Almanac\Astronomy;

use DateTimeImmutable;
use Phil\Almanac\Place;

/**
 * Where an eclipse is seen from: the Sun and the Moon placed in the sky of a place by the methods of Jean Meeus,
 * *Astronomical Algorithms* (2nd ed.), around the greatest of an eclipse `Eclipses` found.
 *
 * A place sees a solar eclipse when the Moon covers part of the Sun there while the Sun is up, and a lunar one when the
 * Moon is up during one of its phases; the terrain and the weather are not counted. The local greatest is within a
 * minute or two, the magnitude within a hundredth: near the edge of the path of a total or annular eclipse, some
 * kilometres either side, the kind is not certain.
 */
final class EclipseViews
{
    /** The Moon's radius in Earth radii, as NASA's eclipse predictions take it for the partial phases… */
    private const float MOON = 0.272488;

    /** …and for totality, down to the bottom of the valleys of its edge. */
    private const float MOON_VALLEYS = 0.272281;

    /** The Sun's radius in Earth radii: 959.63″ at an astronomical unit. */
    private const float SUN = 109.12;

    /** The eclipse of a place is over this many seconds either side of the greatest of the whole eclipse. */
    private const int AROUND = 14400;

    private const int MINUTE = 60;

    /**
     * How an eclipse is seen from the place that sees it best — of several, a region —, or null when none sees it: the
     * places are compared by the kind they see, then by the magnitude, and the first given wins a tie.
     */
    public static function of(SolarEclipse|LunarEclipse $eclipse, Place ...$places): ?EclipseView
    {
        $best = null;

        foreach ($places as $place) {
            $view = $eclipse instanceof SolarEclipse ? self::solar($eclipse, $place) : self::lunar($eclipse, $place);

            if ($view instanceof EclipseView && (!$best instanceof EclipseView || self::depth($view) > self::depth($best))) {
                $best = $view;
            }
        }

        return $best;
    }

    /**
     * What two views are compared by, in order: the whole body is taken, it is touched by more than the penumbra, the
     * magnitude.
     *
     * @return array{bool, bool, float|null}
     */
    private static function depth(EclipseView $view): array
    {
        return [
            match ($view->kind) {
                SolarEclipseKind::Partial, LunarEclipseKind::Partial, LunarEclipseKind::Penumbral => false,
                default => true,
            },
            LunarEclipseKind::Penumbral !== $view->kind,
            $view->magnitude,
        ];
    }

    private static function solar(SolarEclipse $eclipse, Place $place): ?EclipseView
    {
        $vantage = new Vantage($place);
        $greatest = self::greatest($eclipse->at, $vantage);
        $at = null === self::covered($vantage, $greatest) ? null : self::nearest($greatest, self::AROUND, static fn (DateTimeImmutable $at): bool => $vantage->isUp($at, $vantage->sun($at)) && null !== self::covered($vantage, $at));
        $covered = $at instanceof DateTimeImmutable ? self::covered($vantage, $at) : null;

        return null === $covered ? null : new EclipseView($place, $covered[0], $at->setTimezone($place->zone), $covered[1]);
    }

    /**
     * How the Moon covers the Sun at a moment, whether they are up or not, with its magnitude; null when it does not.
     *
     * @return array{SolarEclipseKind, float}|null
     */
    private static function covered(Vantage $vantage, DateTimeImmutable $at): ?array
    {
        $sun = $vantage->sun($at);
        $moon = $vantage->moon($at);
        $separation = Vantage::separation($sun, $moon);
        $sunRadius = asin(self::SUN / Vantage::distance($sun));
        $moonRadius = asin(self::MOON / Vantage::distance($moon));

        return match (true) {
            $separation >= $sunRadius + $moonRadius => null,
            $separation < asin(self::MOON_VALLEYS / Vantage::distance($moon)) - $sunRadius => [SolarEclipseKind::Total, $moonRadius / $sunRadius],
            $separation < $sunRadius - $moonRadius => [SolarEclipseKind::Annular, $moonRadius / $sunRadius],
            default => [SolarEclipseKind::Partial, ($sunRadius + $moonRadius - $separation) / (2 * $sunRadius)],
        };
    }

    private static function lunar(LunarEclipse $eclipse, Place $place): ?EclipseView
    {
        $vantage = new Vantage($place);
        $within = static fn (?array $span, DateTimeImmutable $at): bool => null !== $span && $at >= $span[0] && $at <= $span[1];
        $at = self::nearest($eclipse->at, $eclipse->penumbral[1]->getTimestamp() - $eclipse->at->getTimestamp(), static fn (DateTimeImmutable $at): bool => $vantage->isUp($at, $vantage->moon($at)));

        return $at instanceof DateTimeImmutable ? new EclipseView($place, match (true) {
            $within($eclipse->total, $at) => LunarEclipseKind::Total,
            $within($eclipse->partial, $at) => LunarEclipseKind::Partial,
            default => LunarEclipseKind::Penumbral,
        }, $at->setTimezone($place->zone)) : null;
    }

    /**
     * When the Moon is nearest to the Sun in the sky of a place: they close in, then draw apart, once around the
     * greatest of the eclipse. To the second.
     */
    private static function greatest(DateTimeImmutable $at, Vantage $vantage): DateTimeImmutable
    {
        $separation = static function (int $timestamp) use ($at, $vantage): float {
            $moment = $at->setTimestamp($timestamp);

            return Vantage::separation($vantage->sun($moment), $vantage->moon($moment));
        };
        $before = $at->getTimestamp() - self::AROUND;
        $after = $at->getTimestamp() + self::AROUND;

        while ($before < $after) {
            $middle = intdiv($before + $after, 2);

            if ($separation($middle) > $separation($middle + 1)) {
                $before = $middle + 1;
            } else {
                $after = $middle;
            }
        }

        return $at->setTimestamp($after);
    }

    /**
     * The moment nearest to another, minute by minute either side and so many seconds away at most, at which a body is up.
     *
     * @param callable(DateTimeImmutable): bool $isUp
     */
    private static function nearest(DateTimeImmutable $to, int $within, callable $isUp): ?DateTimeImmutable
    {
        for ($seconds = 0; $seconds <= $within; $seconds += self::MINUTE) {
            foreach ([-$seconds, $seconds] as $moved) {
                $at = $to->setTimestamp($to->getTimestamp() + $moved);

                if ($isUp($at)) {
                    return $at;
                }
            }
        }

        return null;
    }
}
