<?php

declare(strict_types=1);

use Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the transfers, under the prefix the application gives them:
 *
 *     phil_ownership_transfer:
 *         resource: '@PhilOwnershipTransferBundle/config/routes.php'
 *         prefix: /transfers
 *
 * A resource is addressed by its type and its identifier, as phil/ownership-transfer takes them; an identifier holding
 * a slash has no page.
 */
return static function (RoutingConfigurator $routes): void {
    $transfer = ['transfer' => '[0-7][0-9A-HJKMNP-TV-Z]{25}'];
    $resource = ['type' => '[a-z][a-z0-9_-]{0,31}', 'id' => '[^/]{1,191}'];

    $routes->add(OfferController::INDEX, '/')->controller([OfferController::class, 'index'])->methods(['GET']);
    $routes->add(OfferController::SHOW, '/offer/{transfer}')->controller([OfferController::class, 'show'])->methods(['GET'])->requirements($transfer);
    $routes->add(OfferController::ACCEPT, '/offer/{transfer}/accept')->controller([OfferController::class, 'accept'])->methods(['POST'])->requirements($transfer);
    $routes->add(OfferController::DECLINE, '/offer/{transfer}/decline')->controller([OfferController::class, 'decline'])->methods(['POST'])->requirements($transfer);
    $routes->add(OfferController::CANCEL, '/offer/{transfer}/cancel')->controller([OfferController::class, 'cancel'])->methods(['POST'])->requirements($transfer);
    $routes->add(ResourceController::SHOW, '/resource/{type}/{id}')->controller([ResourceController::class, 'show'])->methods(['GET'])->requirements($resource);
    $routes->add(ResourceController::OFFER, '/resource/{type}/{id}')->controller([ResourceController::class, 'offer'])->methods(['POST'])->requirements($resource);
    $routes->add(ResourceController::FORCE_FORM, '/resource/{type}/{id}/force')->controller([ResourceController::class, 'forceForm'])->methods(['GET'])->requirements($resource);
    $routes->add(ResourceController::FORCE, '/resource/{type}/{id}/force')->controller([ResourceController::class, 'force'])->methods(['POST'])->requirements($resource);
};
