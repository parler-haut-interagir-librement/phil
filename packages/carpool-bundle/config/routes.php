<?php

declare(strict_types=1);

use Phil\CarpoolBundle\Infrastructure\Http\BoardController;
use Phil\CarpoolBundle\Infrastructure\Http\RideController;
use Phil\CarpoolBundle\Infrastructure\Http\TeamController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\Requirement;

/*
 * The pages of the bundle, imported under a prefix of the application's choice, behind its firewall:
 *
 *     phil_carpool:
 *         resource: '@PhilCarpoolBundle/config/routes.php'
 *         prefix: /carpool
 */
return static function (RoutingConfigurator $routes): void {
    $event = ['event' => '[A-Za-z0-9][A-Za-z0-9._-]{0,63}'];
    $ride = [...$event, 'ride' => Requirement::UUID];

    $routes->add('phil_carpool_board', '/{event}')
        ->controller([BoardController::class, 'board'])
        ->requirements($event)
        ->methods(['GET']);
    $routes->add('phil_carpool_mine', '/{event}/mine')
        ->controller([BoardController::class, 'mine'])
        ->requirements($event)
        ->methods(['GET']);
    $routes->add('phil_carpool_waiting', '/{event}/waiting')
        ->controller([BoardController::class, 'waiting'])
        ->requirements($event)
        ->methods(['GET', 'POST']);
    $routes->add('phil_carpool_team', '/{event}/team')
        ->controller([TeamController::class, 'team'])
        ->requirements($event)
        ->methods(['GET', 'POST']);
    $routes->add('phil_carpool_offer', '/{event}/rides/new')
        ->controller([RideController::class, 'offer'])
        ->requirements($event)
        ->methods(['GET', 'POST']);
    $routes->add('phil_carpool_ride', '/{event}/rides/{ride}')
        ->controller([RideController::class, 'ride'])
        ->requirements($ride)
        ->methods(['GET', 'POST']);
    $routes->add('phil_carpool_edit', '/{event}/rides/{ride}/edit')
        ->controller([RideController::class, 'edit'])
        ->requirements($ride)
        ->methods(['GET', 'POST']);
};
