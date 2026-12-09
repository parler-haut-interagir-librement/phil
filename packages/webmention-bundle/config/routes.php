<?php

declare(strict_types=1);

use Phil\WebmentionBundle\Infrastructure\Http\ReceiveController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The Webmention endpoint, at the address the application gives it:
 *
 *     phil_webmention:
 *         resource: '@PhilWebmentionBundle/config/routes.php'
 *         prefix: /webmention
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(ReceiveController::ROUTE, '/')->controller(ReceiveController::class)->methods(['POST']);
};
