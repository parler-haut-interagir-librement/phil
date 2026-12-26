<?php

declare(strict_types=1);

use Phil\MenuBuilderUi\Infrastructure\Http\MenuBuilderController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The editor, imported by the application under a prefix its firewall protects:
 *
 *     # config/routes/phil_menu_builder_ui.yaml
 *     phil_menu_builder_ui:
 *         resource: '../../vendor/phil/menu-builder-ui/config/routes.php'
 *         prefix: /admin/menus
 */
return static function (RoutingConfigurator $routes): void {
    $menu = ['menu' => MenuBuilderController::MENU];

    $routes->add(MenuBuilderController::INDEX_ROUTE, '/')->controller([MenuBuilderController::class, 'index'])->methods(['GET']);
    $routes->add(MenuBuilderController::EDIT_ROUTE, '/{menu}')->controller([MenuBuilderController::class, 'edit'])->requirements($menu)->methods(['GET', 'POST']);
    $routes->add(MenuBuilderController::RESET_ROUTE, '/{menu}/reset')->controller([MenuBuilderController::class, 'reset'])->requirements($menu)->methods(['POST']);
};
