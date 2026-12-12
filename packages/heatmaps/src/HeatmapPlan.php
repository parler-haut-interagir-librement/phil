<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\Period\PeriodGranularity;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * What a site measures: the closed list of its mapped routes, the small-number threshold, the finest grid level, the
 * period, and the areas of each route where no click counts.
 *
 * **Only a declared route is mapped**, and only its name is kept: a path that matches none counts nothing, so that a
 * forged path creates no map, and a placeholder such as a user name is never kept.
 */
final readonly class HeatmapPlan
{
    public const int DEFAULT_FINEST_LEVEL = 5;

    /**
     * @param RouteCollection                   $routes        the mapped routes, matched as a GET of the site
     * @param array<string, list<ExcludedArea>> $excludedAreas by route name
     */
    public function __construct(
        public RouteCollection $routes,
        public SmallNumberThreshold $threshold,
        public int $finestLevel = self::DEFAULT_FINEST_LEVEL,
        public PeriodGranularity $granularity = PeriodGranularity::Month,
        public array $excludedAreas = [],
    ) {
        if ($finestLevel < 1 || $finestLevel > GridCell::FINEST_LEVEL) {
            throw InvalidHeatmapValue::because(\sprintf('The finest level of a map is from 1 to %d; %d was given.', GridCell::FINEST_LEVEL, $finestLevel));
        }

        foreach (array_keys($excludedAreas) as $route) {
            if (!$routes->get($route) instanceof Route) {
                throw InvalidHeatmapValue::because(\sprintf('An area is excluded on "%s", which is no declared route.', $route));
            }
        }
    }

    /**
     * The name of the declared route a path matches, or `null`. The query string and the fragment are dropped first:
     * they can carry a token, and none of them is ever kept.
     */
    public function routeOf(string $path): ?string
    {
        $path = substr($path, 0, strcspn($path, '?#'));

        try {
            $route = new UrlMatcher($this->routes, new RequestContext())->match($path)['_route'];
        } catch (RoutingException) {
            return null;
        }

        \assert(\is_string($route));

        return $route;
    }

    public function excludes(string $route, Point $click): bool
    {
        return array_any($this->excludedAreas[$route] ?? [], static fn (ExcludedArea $area): bool => $area->contains($click));
    }
}
