<?php

declare(strict_types=1);

use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The answer to the offer of the browser's zone, under the prefix the application gives it:
 *
 *     phil_timezone_display:
 *         resource: '@PhilTimezoneDisplayBundle/config/routes.php'
 *         prefix: /time-zone
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(OfferController::ROUTE, '/offer')->controller(OfferController::class)->methods(['POST']);
};
