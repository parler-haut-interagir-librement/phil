<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Support;

use Phil\Heatmaps\ExcludedArea;
use Phil\Heatmaps\HeatmapPlan;
use Phil\Heatmaps\Period\PeriodGranularity;
use Phil\Heatmaps\SmallNumberThreshold;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class Plans
{
    public static function routes(): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add('home', new Route('/'));
        $routes->add('product', new Route('/shop/{slug}'));

        return $routes;
    }

    /**
     * @param array<string, list<ExcludedArea>> $excludedAreas
     */
    public static function plan(int $threshold = 3, int $finestLevel = 2, array $excludedAreas = []): HeatmapPlan
    {
        return new HeatmapPlan(self::routes(), SmallNumberThreshold::of($threshold), $finestLevel, PeriodGranularity::Month, $excludedAreas);
    }
}
