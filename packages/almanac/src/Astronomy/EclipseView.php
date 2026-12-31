<?php

declare(strict_types=1);

namespace Phil\Almanac\Astronomy;

use DateTimeImmutable;
use Phil\Almanac\Place;

/**
 * An eclipse as a place sees it, at the deepest moment it is seen there.
 *
 * - `kind` is what the place sees, not what the eclipse is elsewhere: a total solar eclipse is partial from most of
 *   the places that see it, and never hybrid from one.
 * - `at`, in the place's time zone, is the greatest eclipse there; when it happens below the horizon, the moment
 *   nearest to it with the Sun or the Moon up, at its rising or its setting.
 * - `magnitude` is, for a solar eclipse, the fraction of the Sun's diameter covered at that moment, or the Moon's
 *   apparent diameter over the Sun's when it is total or annular; null for a lunar one, the same for every place.
 */
final readonly class EclipseView
{
    public function __construct(
        public Place $place,
        public SolarEclipseKind|LunarEclipseKind $kind,
        public DateTimeImmutable $at,
        public ?float $magnitude = null,
    ) {
    }
}
