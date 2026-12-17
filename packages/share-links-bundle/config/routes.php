<?php

declare(strict_types=1);

use Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress;
use Phil\ShareLinksBundle\Infrastructure\Http\ShareController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages a link opens, under the prefix the application gives them:
 *
 *     phil_share_links:
 *         resource: '@PhilShareLinksBundle/config/routes.php'
 *         prefix: /s
 *
 * The token stays in the path, never in the query string that logs and analytics keep.
 */
return static function (RoutingConfigurator $routes): void {
    $address = ['address' => LinkAddress::REQUIREMENT];

    $routes->add(ShareController::OPEN, '/{address}')->controller([ShareController::class, 'open'])->methods(['GET', 'HEAD', 'POST'])->requirements($address);
    $routes->add(ShareController::OPEN_DESCENDANT, '/{address}/{type}/{id}')->controller([ShareController::class, 'open'])->methods(['GET', 'HEAD', 'POST'])->requirements([...$address, 'type' => '[a-z][a-z0-9_.-]{0,63}', 'id' => '[^/]{1,255}']);
};
