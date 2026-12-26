<?php

declare(strict_types=1);

use Phil\SpacesBundle\Infrastructure\Http\SpaceModulesController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the modules of a space, mounted by the application under a prefix of its choice, behind its firewall:
 *
 *     # config/routes/phil_spaces.yaml
 *     phil_spaces:
 *         resource: '@PhilSpacesBundle/config/routes.php'
 *         prefix: /spaces
 */
return static function (RoutingConfigurator $routes): void {
    $name = '[a-z][a-z0-9_]{0,63}';
    $space = ['kind' => $name];
    $module = $space + ['module' => $name];

    $routes->add(SpaceModulesController::INDEX_ROUTE, '/{kind}/{id}/modules')->controller([SpaceModulesController::class, 'index'])->requirements($space)->methods(['GET']);
    $routes->add(SpaceModulesController::ENABLE_ROUTE, '/{kind}/{id}/modules/{module}/enable')->controller([SpaceModulesController::class, 'enable'])->requirements($module)->methods(['POST']);
    $routes->add(SpaceModulesController::DISABLE_ROUTE, '/{kind}/{id}/modules/{module}/disable')->controller([SpaceModulesController::class, 'disable'])->requirements($module)->methods(['POST']);
    $routes->add(SpaceModulesController::SETTINGS_ROUTE, '/{kind}/{id}/modules/{module}/settings')->controller([SpaceModulesController::class, 'settings'])->requirements($module)->methods(['GET', 'POST']);
    $routes->add(SpaceModulesController::PERMISSIONS_ROUTE, '/{kind}/{id}/modules/{module}/permissions')->controller([SpaceModulesController::class, 'permissions'])->requirements($module)->methods(['GET', 'POST']);
    $routes->add(SpaceModulesController::RESET_TABS_ROUTE, '/{kind}/{id}/tabs/reset')->controller([SpaceModulesController::class, 'resetTabs'])->requirements($space)->methods(['POST']);
    $routes->add(SpaceModulesController::MOVE_TAB_ROUTE, '/{kind}/{id}/tabs/{module}/move')->controller([SpaceModulesController::class, 'moveTab'])->requirements($module)->methods(['POST']);
};
