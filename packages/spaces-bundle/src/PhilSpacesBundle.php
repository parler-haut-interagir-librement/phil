<?php

declare(strict_types=1);

namespace Phil\SpacesBundle;

use Override;
use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use Phil\SpacesBundle\Application\Contract\SpaceKindInterface;
use Phil\SpacesBundle\Application\SpaceAccess;
use Phil\SpacesBundle\Application\SpaceAdministration;
use Phil\SpacesBundle\Application\SpaceKinds;
use Phil\SpacesBundle\Infrastructure\DependencyInjection\ModuleRegistryFactory;
use Phil\SpacesBundle\Infrastructure\Doctrine\DoctrineSpaceStore;
use Phil\SpacesBundle\Infrastructure\Http\ModuleLabels;
use Phil\SpacesBundle\Infrastructure\Http\ModuleList;
use Phil\SpacesBundle\Infrastructure\Http\SettingsForm;
use Phil\SpacesBundle\Infrastructure\Http\SpaceGuard;
use Phil\SpacesBundle\Infrastructure\Http\SpaceModulesController;
use Phil\SpacesBundle\Infrastructure\RequestSpaceStore;
use Phil\SpacesBundle\Infrastructure\Security\SpaceVoter;
use Phil\SpacesBundle\Infrastructure\Twig\SpacesExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * phil/spaces in Symfony: the modules declared as services or in the configuration, what each space chose kept in
 * Doctrine, the permissions of the modules asked with `is_granted()`, and the pages where a space manages its modules.
 *
 * ```yaml
 * phil_spaces:
 *     modules:
 *         - { name: forum, label: Forum, permissions: { forum.post: [member] } }
 * ```
 */
final class PhilSpacesBundle extends AbstractBundle
{
    public const string DEFAULT_LAYOUT = '@PhilSpaces/layout.html.twig';

    /** The tag of the services that are a `Phil\Spaces\ModuleDefinition`. */
    public const string MODULE_TAG = 'phil_spaces.module';

    /** The tag of the services that describe a kind of space. */
    public const string KIND_TAG = 'phil_spaces.kind';

    #[Override]
    protected string $extensionAlias = 'phil_spaces';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->enumNode('store')
                    ->info('Where the choices of the spaces are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the table.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->arrayNode('modules')
                    ->info('Modules declared here, as ModuleDefinition::fromArray() reads them, before those declared as services.')
                    ->variablePrototype()
                        ->validate()->ifTrue(static fn (mixed $module): bool => !\is_array($module))->thenInvalid('A module is a map of name, label, kinds, requires, permissions, settings and tab; %s is not.')->end()
                    ->end()
                ->end()
                ->arrayNode('pages')
                    ->info('The pages where a space manages its modules, served with TwigBundle, SecurityBundle and, for its layout, PhilUxKitBundle, once the application imports @PhilSpacesBundle/config/routes.php.')
                    ->canBeDisabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The Twig layout the pages extend; it defines the "title" and "content" blocks.')
                            ->cannotBeEmpty()
                            ->defaultValue(self::DEFAULT_LAYOUT)
                        ->end()
                        ->scalarNode('translation_domain')
                            ->info('The translation domain of the labels of the modules, their settings, their permissions and the roles.')
                            ->cannotBeEmpty()
                            ->defaultValue('messages')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('doctrine')) {
            return;
        }

        $manager = 'default';

        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $named = \is_array($config) ? $config['entity_manager'] ?? null : null;
            $manager = \is_string($named) && '' !== $named ? $named : $manager;
        }

        $mappings = ['mappings' => ['PhilSpacesBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\SpacesBundle\Domain\Model',
        ]]];

        $builder->prependExtensionConfig('doctrine', ['orm' => 'default' === $manager ? $mappings : ['entity_managers' => [$manager => $mappings]]]);
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{store: string, entity_manager: string, modules: list<array<mixed>>, pages: array{enabled: bool, layout: string, translation_domain: string}} $config */
        $modules = $config['modules'];

        // A wrong definition stops the build of the container, not the first page.
        array_map(ModuleDefinition::fromArray(...), $modules);

        $builder->registerForAutoconfiguration(ModuleDefinition::class)->addTag(self::MODULE_TAG);
        $builder->registerForAutoconfiguration(SpaceKindInterface::class)->addTag(self::KIND_TAG);

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set('phil_spaces.store', InMemorySpaceStore::class);
        } else {
            $services->set('phil_spaces.store', DoctrineSpaceStore::class)
                ->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
        }

        $services->set(RequestSpaceStore::class)
            ->args([new Reference('phil_spaces.store')])
            ->tag('kernel.reset', ['method' => 'reset']);
        $services->alias(SpaceStoreInterface::class, RequestSpaceStore::class)->public();

        $services->set(ModuleRegistry::class)
            ->factory(ModuleRegistryFactory::create(...))
            ->args([$modules, tagged_iterator(self::MODULE_TAG)])
            ->public();
        $services->set(Spaces::class)
            ->args([
                new Reference(ModuleRegistry::class),
                // Not the interface: Symfony points its alias at a store of the application, past this memory.
                new Reference(RequestSpaceStore::class),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->public();
        $services->set(SpaceKinds::class)->args([tagged_iterator(self::KIND_TAG)]);
        // Every page that asks a right builds the voter below: lazy, it opens neither the registry nor the store for it.
        $services->set(SpaceAccess::class)->args([new Reference(Spaces::class), new Reference(SpaceKinds::class)])->lazy()->public();
        $services->set(SpaceAdministration::class)->args([new Reference(Spaces::class)])->public();
        $services->set(SpaceVoter::class)->args([new Reference(SpaceAccess::class)])->tag('security.voter');

        if (!$this->hasBundles($builder, 'TwigBundle')) {
            return;
        }

        $services->set(SpacesExtension::class)
            ->args([new Reference(Spaces::class)])
            ->tag('twig.attribute_extension')
            ->tag('twig.runtime');

        $layout = $config['pages']['layout'];
        $needed = self::DEFAULT_LAYOUT === $layout ? ['SecurityBundle', 'PhilUxKitBundle'] : ['SecurityBundle'];

        if ($config['pages']['enabled'] && $this->hasBundles($builder, ...$needed)) {
            $this->registerPages($container, $layout, $config['pages']['translation_domain']);
        }
    }

    private function registerPages(ContainerConfigurator $container, string $layout, string $domain): void
    {
        $services = $container->services();
        $services->set(ModuleLabels::class)->args([new Reference('translator'), $domain]);
        $services->set(ModuleList::class)->args([new Reference(Spaces::class), new Reference(ModuleLabels::class)]);
        $services->set(SettingsForm::class)->args([new Reference(ModuleLabels::class)]);
        $services->set(SpaceGuard::class)->args([
            new Reference('security.authorization_checker'),
            new Reference('security.csrf.token_manager'),
            new Reference('twig'),
            new Reference('router'),
            new Reference(SpaceKinds::class),
            new Reference(ModuleLabels::class),
            $layout,
        ]);
        $services->set(SpaceModulesController::class)
            ->args([
                new Reference(SpaceGuard::class),
                new Reference(Spaces::class),
                new Reference(SpaceAdministration::class),
                new Reference(ModuleList::class),
                new Reference(ModuleLabels::class),
                new Reference(SettingsForm::class),
            ])
            ->tag('controller.service_arguments')
            ->public();
    }

    private function hasBundles(ContainerBuilder $builder, string ...$names): bool
    {
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && [] === array_diff($names, array_keys($bundles));
    }
}
