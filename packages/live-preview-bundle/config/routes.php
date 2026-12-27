<?php

declare(strict_types=1);

use Phil\LivePreviewBundle\Infrastructure\Http\FrameController;
use Phil\LivePreviewBundle\Infrastructure\Http\PreviewController;
use Phil\LivePreviewBundle\Infrastructure\Http\Routes;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The frame and the previews, imported by the application under a prefix of its choice, behind its firewall:
 *
 *     # config/routes/phil_live_preview.yaml
 *     phil_live_preview:
 *         resource: '@PhilLivePreviewBundle/config/routes.php'
 *         prefix: /admin/_preview
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(Routes::FRAME, '/frame')->controller(FrameController::class)->methods(['GET']);
    $routes->add(Routes::RENDER, '/render/{target}/{mode}/{id}')
        ->controller(PreviewController::class)
        ->methods(['POST'])
        ->defaults(['id' => null])
        ->requirements(['target' => '[A-Za-z0-9_-]{1,64}', 'mode' => '[A-Za-z0-9_-]{1,64}', 'id' => '[A-Za-z0-9_.:-]{1,128}']);
};
