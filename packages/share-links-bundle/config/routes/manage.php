<?php

declare(strict_types=1);

use Phil\ShareLinksBundle\Infrastructure\Http\ManageController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The page that manages the links of a resource, under the prefix the application gives it, behind its firewall:
 *
 *     phil_share_links_manage:
 *         resource: '@PhilShareLinksBundle/config/routes/manage.php'
 *         prefix: /admin/share-links
 *
 * A GET changes nothing; creating and revoking are POSTs with the CSRF token `phil_share_links_manage`.
 */
return static function (RoutingConfigurator $routes): void {
    $resource = ['type' => '[a-z][a-z0-9_.-]{0,63}', 'id' => '[^/]{1,255}'];

    $routes->add(ManageController::INDEX, '/{type}/{id}')->controller([ManageController::class, 'index'])->methods(['GET', 'HEAD'])->requirements($resource);
    $routes->add(ManageController::CREATE, '/{type}/{id}')->controller([ManageController::class, 'create'])->methods(['POST'])->requirements($resource);
    $routes->add(ManageController::REVOKE, '/{type}/{id}/links/{link}/revoke')->controller([ManageController::class, 'revoke'])->methods(['POST'])->requirements([...$resource, 'link' => '[^/]{1,255}']);
};
