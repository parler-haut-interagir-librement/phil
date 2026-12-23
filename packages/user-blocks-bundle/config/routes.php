<?php

declare(strict_types=1);

use Phil\UserBlocksBundle\Infrastructure\Http\SettingsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The member's settings page, imported by the application under the prefix of its choice, behind its firewall:
 *
 *     phil_user_blocks:
 *         resource: '@PhilUserBlocksBundle/config/routes.php'
 *         prefix: /settings/blocks
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(SettingsController::ROUTE, '/')
        ->controller(SettingsController::class)
        ->methods(['GET', 'POST']);
};
