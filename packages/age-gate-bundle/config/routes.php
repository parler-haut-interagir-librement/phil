<?php

declare(strict_types=1);

use Phil\AgeGateBundle\Infrastructure\Http\DeclarationController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The answer to the age form, under the prefix the application gives it:
 *
 *     phil_age_gate:
 *         resource: '@PhilAgeGateBundle/config/routes.php'
 *         prefix: /age
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(DeclarationController::ROUTE, '/declaration')->controller(DeclarationController::class)->methods(['POST']);
};
