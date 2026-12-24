<?php

declare(strict_types=1);

use Phil\UxKitBundle\Infrastructure\Showcase\ShowcaseController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The showcase of the recipes, once `phil_ux_kit.showcase.enabled` is on, mounted by the application under a prefix of
 * its choice:
 *
 *     # config/routes/phil_ux_kit.yaml
 *     phil_ux_kit_showcase:
 *         resource: '@PhilUxKitBundle/config/routes.php'
 *         prefix: /components
 */
return static function (RoutingConfigurator $routes): void {
    $recipe = ['recipe' => '[a-z0-9][a-z0-9-]*'];

    $routes->add(ShowcaseController::INDEX_ROUTE, '/')
        ->controller([ShowcaseController::class, 'index'])
        ->methods(['GET', 'HEAD']);

    $routes->add(ShowcaseController::RECIPE_ROUTE, '/{recipe}')
        ->controller([ShowcaseController::class, 'recipe'])
        ->requirements($recipe)
        ->methods(['GET', 'HEAD']);

    $routes->add(ShowcaseController::PLAYGROUND_ROUTE, '/{recipe}/playground')
        ->controller([ShowcaseController::class, 'playground'])
        ->requirements($recipe)
        ->methods(['GET', 'HEAD']);

    $routes->add(ShowcaseController::FRAME_ROUTE, '/{recipe}/frame')
        ->controller([ShowcaseController::class, 'frame'])
        ->requirements($recipe)
        ->methods(['GET', 'HEAD']);
};
