<?php

declare(strict_types=1);

use Phil\ContentTransferBundle\Infrastructure\Http\ExportController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The source site's export, under the prefix the application gives it:
 *
 *     phil_content_transfer:
 *         resource: '@PhilContentTransferBundle/config/routes.php'
 *         prefix: /content-transfer
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(ExportController::ROUTE, '/export')->controller(ExportController::class)->methods(['GET']);
};
