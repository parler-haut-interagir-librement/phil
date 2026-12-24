<?php

declare(strict_types=1);

use Phil\IndexnowBundle\Infrastructure\Http\KeyFileController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The key file, at the root of the site by default; with a `key_location` in a folder, import it under that folder:
 *
 *     phil_indexnow:
 *         resource: '@PhilIndexnowBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    // By its attribute: a route added here cannot carry a priority.
    $routes->import(KeyFileController::class, 'attribute');
};
