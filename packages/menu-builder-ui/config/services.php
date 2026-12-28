<?php

declare(strict_types=1);

use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Application\Contract\MenuAccess;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\MenuEditor;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Application\StartingOutline;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Domain\Repository\OutlineRepository;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use Phil\MenuBuilderUi\Infrastructure\Http\MenuBuilderController;
use Phil\MenuBuilderUi\Infrastructure\Security\SecurityMenuAccess;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/*
 * The services of the package, imported by an application with phil/menu-bundle, which may then replace any of them:
 *
 *     # config/services.yaml
 *     imports:
 *         - { resource: '../vendor/phil/menu-builder-ui/config/services.php' }
 *
 * The application declares the menus to edit, one `StoredMenu` each, and the destinations they may lead to.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    // Symfony reads #[AutoconfigureTag] on the class of a service, not on the interfaces it implements.
    $builder->registerForAutoconfiguration(DestinationProvider::class)->addTag(DestinationProvider::TAG);

    $container->parameters()
        ->set('phil_menu_builder_ui.locales', ['%kernel.default_locale%'])
        ->set('phil_menu_builder_ui.attribute', 'ROLE_ADMIN')
        ->set('phil_menu_builder_ui.choices', 50)
        ->set('phil_menu_builder_ui.layout', '@PhilMenuBuilderUi/layout.html.twig');

    $services = $container->services();
    $locales = param('phil_menu_builder_ui.locales');

    $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
    $services->set(DoctrineOutlineRepository::class)->args([service('doctrine.orm.entity_manager')]);
    $services->alias(OutlineRepository::class, DoctrineOutlineRepository::class);
    $services->set(SecurityMenuAccess::class)->args([service('security.authorization_checker')->nullOnInvalid(), param('phil_menu_builder_ui.attribute')]);
    $services->alias(MenuAccess::class, SecurityMenuAccess::class);

    $services->set(Destinations::class)->args([tagged_iterator(DestinationProvider::TAG)]);
    $services->set(OutlineItems::class)->args([service(Destinations::class), $locales]);
    $services->set(StartingOutline::class)->args([service(Destinations::class), $locales, service('translator')->nullOnInvalid()]);
    $services->set(MenuEditor::class)->public()->args([
        tagged_iterator(StoredMenu::TAG),
        service(OutlineRepository::class),
        service(Destinations::class),
        service(StartingOutline::class),
        service(ClockInterface::class),
        service('event_dispatcher')->nullOnInvalid(),
        $locales,
    ]);

    $services->set(MenuBuilderController::class)->tag('controller.service_arguments')->args([
        service(MenuEditor::class),
        service(Destinations::class),
        service(OutlineItems::class),
        service(MenuAccess::class),
        service('security.csrf.token_manager'),
        service('twig'),
        service('router'),
        $locales,
        param('phil_menu_builder_ui.choices'),
        param('phil_menu_builder_ui.layout'),
    ]);
};
