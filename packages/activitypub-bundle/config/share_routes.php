<?php

declare(strict_types=1);

use Phil\ActivitypubBundle\Infrastructure\Http\ShareController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The page that shares an address of the site on the Fediverse, imported once `phil_activitypub.share.enabled` is on;
 * a prefix, such as the locale, may be added:
 *
 *     phil_activitypub_share:
 *         resource: '@PhilActivitypubBundle/config/share_routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(ShareController::ROUTE, '/share-to-fediverse')->controller(ShareController::class)->methods(['GET', 'POST']);
};
