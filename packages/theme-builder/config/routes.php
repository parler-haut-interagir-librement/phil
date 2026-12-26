<?php

declare(strict_types=1);

use Phil\ThemeBuilder\Web\ThemeFile;
use Phil\ThemeBuilder\Web\ThemePreviewController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\EnumRequirement;

/*
 * The page of the themes, imported by the application under a prefix its firewall protects:
 *
 *     # config/routes/phil_theme_builder.yaml
 *     phil_theme_builder:
 *         resource: '../../vendor/phil/theme-builder/config/routes.php'
 *         prefix: /admin/theme
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(ThemePreviewController::PAGE_ROUTE, '/')->controller([ThemePreviewController::class, 'page'])->methods(['GET']);
    $routes->add(ThemePreviewController::RESULT_ROUTE, '/result')->controller([ThemePreviewController::class, 'result'])->methods(['GET']);
    $routes->add(ThemePreviewController::STYLESHEET_ROUTE, '/preview.css')->controller([ThemePreviewController::class, 'stylesheet'])->methods(['GET']);
    $routes->add(ThemePreviewController::FILE_ROUTE, '/file/{file}')->controller([ThemePreviewController::class, 'file'])->requirements(['file' => new EnumRequirement(ThemeFile::class)])->methods(['GET']);
};
