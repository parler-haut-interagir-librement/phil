<?php

declare(strict_types=1);

use Phil\SitemapBundle\Infrastructure\Http\RobotsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * `/robots.txt`, with the groups of `phil_sitemap.robots` and the Sitemap line of the host asked, imported by an
 * application that has no robots.txt of its own:
 *
 *     # config/routes/phil_sitemap.yaml
 *     phil_sitemap_robots:
 *         resource: '@PhilSitemapBundle/config/robots.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(RobotsController::ROUTE, '/robots.txt')
        ->controller(RobotsController::class)
        ->methods(['GET']);
};
