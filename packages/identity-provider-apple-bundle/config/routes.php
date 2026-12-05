<?php

declare(strict_types=1);

use Phil\IdentityProviderAppleBundle\Infrastructure\Http\NotificationController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The endpoint of Apple's server-to-server notifications. The sign-in itself goes through the routes of
 * phil/identity-provider-bundle, /login/with/apple and its callback.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(NotificationController::ROUTE, '/notifications')->controller(NotificationController::class)->methods(['POST'])->stateless();
};
