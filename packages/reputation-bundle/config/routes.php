<?php

declare(strict_types=1);

use Phil\ReputationBundle\Infrastructure\Http\HistoryController;
use Phil\ReputationBundle\Infrastructure\Http\MemberController;
use Phil\ReputationBundle\Infrastructure\Http\SerialVotesController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The member's page and those of the moderators, imported by the application under the prefix of its choice, behind its
 * firewall:
 *
 *     phil_reputation:
 *         resource: '@PhilReputationBundle/config/routes.php'
 *         prefix: /reputation
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(HistoryController::ROUTE, '/')
        ->controller(HistoryController::class)
        ->methods(['GET']);
    $routes->add(SerialVotesController::ROUTE, '/serial-votes')
        ->controller(SerialVotesController::class)
        ->methods(['GET']);
    $routes->add(MemberController::ROUTE, '/members/{member}')
        ->controller(MemberController::class)
        // The identifiers of an application may hold a slash.
        ->requirements(['member' => '.+'])
        ->methods(['GET', 'POST']);
};
