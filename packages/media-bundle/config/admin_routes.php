<?php

declare(strict_types=1);

use Phil\MediaBundle\Infrastructure\Admin\MediaAdminController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The file explorer, imported by the application under a prefix its firewall protects:
 *
 *     # config/routes/phil_media_admin.yaml
 *     phil_media_admin:
 *         resource: '@PhilMediaBundle/config/admin_routes.php'
 *         prefix: /admin/media
 */
return static function (RoutingConfigurator $routes): void {
    $id = ['id' => MediaAdminController::ID];

    $routes->add(MediaAdminController::INDEX_ROUTE, '/')->controller([MediaAdminController::class, 'index'])->methods(['GET']);
    $routes->add(MediaAdminController::UPLOAD_ROUTE, '/upload')->controller([MediaAdminController::class, 'upload'])->methods(['POST']);
    $routes->add(MediaAdminController::COLLECTION_ROUTE, '/collections')->controller([MediaAdminController::class, 'createCollection'])->methods(['POST']);
    $routes->add(MediaAdminController::RENAME_ROUTE, '/{id}/rename')->controller([MediaAdminController::class, 'rename'])->requirements($id)->methods(['POST']);
    $routes->add(MediaAdminController::MOVE_ROUTE, '/{id}/move')->controller([MediaAdminController::class, 'move'])->requirements($id)->methods(['POST']);
    $routes->add(MediaAdminController::ATTACHMENTS_ROUTE, '/{id}/attachments')->controller([MediaAdminController::class, 'attachments'])->requirements($id)->methods(['GET']);
    $routes->add(MediaAdminController::DELETE_ROUTE, '/{id}/delete')->controller([MediaAdminController::class, 'delete'])->requirements($id)->methods(['POST']);
};
