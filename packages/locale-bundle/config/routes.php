<?php

declare(strict_types=1);

use Phil\LocaleBundle\Infrastructure\Http\ChooseLocaleController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Where the switcher posts a choice, under the prefix the application gives it:
 *
 *     phil_locale:
 *         resource: '@PhilLocaleBundle/config/routes.php'
 *         prefix: /locale
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(ChooseLocaleController::ROUTE, '/choose')->controller(ChooseLocaleController::class)->methods(['POST']);
};
