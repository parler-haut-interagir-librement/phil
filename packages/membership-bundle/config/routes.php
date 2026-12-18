<?php

declare(strict_types=1);

use Phil\MembershipBundle\Domain\Membership\CardCode;
use Phil\MembershipBundle\Infrastructure\Http\CardController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The address a member card's QR code opens, under the prefix the application gives it:
 *
 *     phil_membership:
 *         resource: '@PhilMembershipBundle/config/routes.php'
 *         prefix: /membership
 *
 * The code stays in the path, never in the query string that logs and analytics keep.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(CardController::ROUTE, '/card/{code}')
        ->controller(CardController::class)
        ->methods(['GET', 'HEAD'])
        ->requirements(['code' => CardCode::PATTERN]);
};
