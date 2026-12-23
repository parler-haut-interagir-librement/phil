<?php

declare(strict_types=1);

use Phil\PressKitBundle\Infrastructure\Http\PressKitController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The public pages of the press kits, at the address the application gives them:
 *
 *     phil_press_kit:
 *         resource: '@PhilPressKitBundle/config/routes.php'
 *         prefix: /press
 */
return static function (RoutingConfigurator $routes): void {
    $key = '[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?';

    $routes->add(PressKitController::PAGE, '/{key}')
        ->controller([PressKitController::class, 'page'])
        ->requirements(['key' => $key])
        ->methods(['GET', 'HEAD']);

    $routes->add(PressKitController::ARCHIVE, '/{key}/press-kit.zip')
        ->controller([PressKitController::class, 'archive'])
        ->requirements(['key' => $key])
        ->methods(['GET', 'HEAD']);

    $routes->add(PressKitController::FILE, '/{key}/media/{medium}')
        ->controller([PressKitController::class, 'file'])
        ->requirements(['key' => $key, 'medium' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])
        ->methods(['GET', 'HEAD']);
};
