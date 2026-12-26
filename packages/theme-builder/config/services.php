<?php

declare(strict_types=1);

use Phil\ThemeBuilder\Format\DtcgFormat;
use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\ThemeBuilder\Web\ThemePreviewController;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * The services of the package, imported by an application that wants the page of the themes or the builder injected:
 *
 *     # config/services.yaml
 *     imports:
 *         - { resource: '../vendor/phil/theme-builder/config/services.php' }
 */
return static function (ContainerConfigurator $container): void {
    $tokens = '%kernel.project_dir%/vendor/phil/ux-css/css/tokens';

    $container->parameters()
        // In cascade order; a site adds its own sheet last, so that a theme is checked on what it serves.
        ->set('phil_theme_builder.sheets', [$tokens.'/palette.css', $tokens.'/colors.css', $tokens.'/dimensions.css'])
        ->set('phil_theme_builder.attribute', 'ROLE_ADMIN')
        ->set('phil_theme_builder.layout', '@PhilThemeBuilder/layout.html.twig')
    ;

    $services = $container->services();

    $services->set(ThemeBuilder::class)->factory([ThemeBuilder::class, 'fromList'])->args([param('phil_theme_builder.sheets')]);
    $services->set(DtcgFormat::class)->args([service(ThemeBuilder::class)]);
    $services->set(ShadcnFormat::class)->args([service(ThemeBuilder::class)]);

    $services->set(ThemePreviewController::class)->tag('controller.service_arguments')->args([
        service(ThemeBuilder::class),
        service('twig'),
        service('security.authorization_checker')->nullOnInvalid(),
        param('phil_theme_builder.attribute'),
        param('phil_theme_builder.layout'),
    ]);
};
