<?php

declare(strict_types=1);

namespace Phil\Almanac\Rule;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Override;
use Phil\Almanac\Astronomy\Eclipses;
use Phil\Almanac\Astronomy\EclipseView;
use Phil\Almanac\Astronomy\EclipseViews;
use Phil\Almanac\Astronomy\LunarEclipse;
use Phil\Almanac\Astronomy\LunarEclipseKind;
use Phil\Almanac\Astronomy\SolarEclipse;
use Phil\Almanac\Astronomy\SolarEclipseKind;
use Phil\Almanac\Place;

/**
 * The greatest of every eclipse of the year, in the time zone, of one kind or all: `solar eclipse`, `total solar
 * eclipse`, `annular solar eclipse`, `hybrid solar eclipse`, `partial solar eclipse`, `lunar eclipse`, `total lunar
 * eclipse`, `partial lunar eclipse`, `penumbral lunar eclipse`. A year may have none of a kind.
 *
 * `visible from 45.5017 -73.5673, 48.8566 2.3522` after any of them keeps those seen from one of the places at least,
 * each a latitude and a longitude in decimal degrees: `total solar eclipse visible from 45.5017 -73.5673` is an eclipse
 * total somewhere, seen from there, be it partial.
 */
final readonly class EclipseRule implements WithinTheYear
{
    /**
     * @param list<Place> $places
     */
    private function __construct(
        public bool $solar,
        public SolarEclipseKind|LunarEclipseKind|null $kind,
        public array $places = [],
    ) {
    }

    public static function solar(?SolarEclipseKind $kind = null): self
    {
        return new self(true, $kind);
    }

    public static function lunar(?LunarEclipseKind $kind = null): self
    {
        return new self(false, $kind);
    }

    /**
     * The same eclipses, only those seen from one of the places at least; without a place, all of them. The coordinates
     * are kept to the sixth decimal, a tenth of a metre, as the text writes them; the time zones are not.
     */
    public function visibleFrom(Place ...$places): self
    {
        $utc = new DateTimeZone('UTC');

        return new self($this->solar, $this->kind, array_values(array_map(static fn (Place $place): Place => new Place(round($place->latitude, 6), round($place->longitude, 6), $utc), $places)));
    }

    /**
     * Its eclipses whose greatest falls between two moments, the first included and the second not, in order.
     *
     * @return list<SolarEclipse|LunarEclipse>
     */
    public function eclipses(DateTimeInterface $from, DateTimeInterface $until): array
    {
        return array_values(array_filter(
            $this->solar ? Eclipses::solar($from, $until) : Eclipses::lunar($from, $until),
            fn (SolarEclipse|LunarEclipse $eclipse): bool => (null === $this->kind || $eclipse->kind === $this->kind)
                && ([] === $this->places || EclipseViews::of($eclipse, ...$this->places) instanceof EclipseView),
        ));
    }

    #[Override]
    public function in(int $year, DateTimeZone $zone): array
    {
        $from = Days::of($year, 1, 1, $zone);

        return array_map(
            static fn (SolarEclipse|LunarEclipse $eclipse): DateTimeImmutable => $eclipse->at->setTimezone($zone),
            $this->eclipses($from, $from->modify('+1 year')),
        );
    }

    #[Override]
    public function isInstant(): bool
    {
        return true;
    }

    #[Override]
    public function __toString(): string
    {
        $text = ltrim(\sprintf('%s %s eclipse', $this->kind?->value, $this->solar ? 'solar' : 'lunar'));
        $places = array_map(static fn (Place $place): string => self::degrees($place->latitude).' '.self::degrees($place->longitude), $this->places);

        return [] === $places ? $text : $text.' visible from '.implode(', ', $places);
    }

    private static function degrees(float $angle): string
    {
        return rtrim(rtrim(\sprintf('%.6F', $angle), '0'), '.');
    }
}
