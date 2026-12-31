<?php

declare(strict_types=1);

namespace Phil\AlmanacBundle\Application;

use DateInterval;
use Phil\Almanac\Astronomy\EclipseView;
use Phil\Almanac\Astronomy\EclipseViews;
use Phil\Almanac\Astronomy\LunarEclipse;
use Phil\Almanac\Astronomy\SolarEclipse;
use Phil\Almanac\ComputedDate;
use Phil\Almanac\Place;
use Phil\Almanac\Rule\EclipseRule;

/**
 * The eclipses as the region of the site sees them: the places of `phil_almanac.eclipses.visible_from`, and whether
 * those none of them sees are left out.
 */
final readonly class LocalEclipses
{
    /**
     * @param list<string> $visibleFrom names of `phil_almanac.places`; none when the site has no region
     */
    public function __construct(
        private Places $places,
        private array $visibleFrom = [],
        private bool $onlyVisible = false,
    ) {
    }

    /**
     * Whether the site has a region an eclipse is seen from, or not.
     */
    public function hasRegion(): bool
    {
        return [] !== $this->visibleFrom;
    }

    /**
     * How the region sees an eclipse, from the place that sees it best; null when none sees it, or without a region.
     */
    public function view(SolarEclipse|LunarEclipse $eclipse): ?EclipseView
    {
        return EclipseViews::of($eclipse, ...$this->region());
    }

    /**
     * Whether the site shows an eclipse: every one, or with `only_visible` those its region sees.
     */
    public function shows(SolarEclipse|LunarEclipse $eclipse): bool
    {
        return !$this->onlyVisible || $this->view($eclipse) instanceof EclipseView;
    }

    /**
     * The eclipse a date of the almanac is, found again from its rule; null for any other date, and for one an offset
     * moves away from its eclipse.
     */
    public static function eclipseOf(ComputedDate $date): SolarEclipse|LunarEclipse|null
    {
        $rule = $date->definition->rule;

        return $rule instanceof EclipseRule
            ? $rule->eclipses($date->span->start, $date->span->start->add(new DateInterval($date->span->allDay ? 'P1D' : 'PT1S')))[0] ?? null
            : null;
    }

    /**
     * @return list<Place>
     */
    private function region(): array
    {
        return array_map($this->places->get(...), $this->visibleFrom);
    }
}
