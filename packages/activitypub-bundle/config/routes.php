<?php

declare(strict_types=1);

use Phil\ActivitypubBundle\Infrastructure\Http\ActorController;
use Phil\ActivitypubBundle\Infrastructure\Http\FollowersController;
use Phil\ActivitypubBundle\Infrastructure\Http\InboxController;
use Phil\ActivitypubBundle\Infrastructure\Http\ObjectController;
use Phil\ActivitypubBundle\Infrastructure\Http\OutboxController;
use Phil\ActivitypubBundle\Infrastructure\Http\WebFingerController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * WebFinger, the actors, their inboxes, collections and objects, imported without a prefix since WebFinger lives under /.well-known:
 *
 *     phil_activitypub:
 *         resource: '@PhilActivitypubBundle/config/routes.php'
 *
 * The ids of the actors returned by LocalActors are the addresses of phil_activitypub_actor.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(WebFingerController::ROUTE, '/.well-known/webfinger')->controller(WebFingerController::class)->methods(['GET']);
    $routes->add(ActorController::ROUTE, '/actors/{username}')->controller(ActorController::class)->methods(['GET']);
    $routes->add(InboxController::ROUTE, '/actors/{username}/inbox')->controller(InboxController::class)->methods(['POST']);
    $routes->add(OutboxController::ROUTE, '/actors/{username}/outbox')->controller(OutboxController::class)->methods(['GET']);
    $routes->add(FollowersController::ROUTE, '/actors/{username}/followers')->controller(FollowersController::class)->methods(['GET']);
    $routes->add(ObjectController::ROUTE, '/actors/{username}/objects/{key}')->controller(ObjectController::class)->requirements(['key' => '[A-Za-z0-9_-]{1,64}'])->methods(['GET']);
    $routes->add(InboxController::SHARED_ROUTE, '/inbox')->controller(InboxController::class)->methods(['POST']);
};
