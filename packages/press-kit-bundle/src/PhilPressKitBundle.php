<?php

declare(strict_types=1);

namespace Phil\PressKitBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Application\PressKitArchive;
use Phil\PressKitBundle\Application\PressKits;
use Phil\PressKitBundle\Application\PressKitText;
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Infrastructure\Doctrine\DbalPressKitStore;
use Phil\PressKitBundle\Infrastructure\Doctrine\PressKitSchemaListener;
use Phil\PressKitBundle\Infrastructure\Doctrine\PressKitTables;
use Phil\PressKitBundle\Infrastructure\Http\PressKitController;
use Phil\PressKitBundle\Infrastructure\Media\MediaLibraryKitFiles;
use Phil\PressKitBundle\Infrastructure\Memory\InMemoryPressKitStore;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A press kit in a Symfony application: the kits in a Doctrine DBAL table added to the schema the ORM generates, the
 * `PressKits` service that shows them once published and their releases once out of embargo, their archive in one ZIP
 * file, and the public pages of `config/routes.php`. Logos, photos and portraits are media of phil/media-bundle.
 *
 * ```yaml
 * phil_press_kit:
 *     store: doctrine                # or "memory" for tests
 *     template: '@PhilPressKit/page.html.twig'
 *     archive: { max_bytes: 104857600 }
 * ```
 */
final class PhilPressKitBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_press_kit';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the press kits are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the table.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table_prefix')
                    ->info('The prefix of the table, <prefix>kit.')
                    ->defaultValue(PressKitTables::DEFAULT_PREFIX)
                    ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(PressKitTables::PREFIX_PATTERN, $prefix))->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.')->end()
                ->end()
                ->scalarNode('template')
                    ->info('The template of the page of a kit, given the kit as "press_kit".')
                    ->cannotBeEmpty()
                    ->defaultValue('@PhilPressKit/page.html.twig')
                ->end()
                ->arrayNode('archive')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_bytes')
                            ->info('The most bytes the files of the media of one archive may weigh together.')
                            ->min(1)
                            ->defaultValue(PressKitArchive::DEFAULT_MAX_BYTES)
                        ->end()
                        ->arrayNode('headings')
                            ->info('The headings of press-kit.md, by section, in the language of the kits.')
                            ->useAttributeAsKey('section')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->validate()->ifTrue(static fn (array $headings): bool => [] !== array_diff_key($headings, PressKitText::HEADINGS))->thenInvalid('The sections of the headings are '.implode(', ', array_keys(PressKitText::HEADINGS)).'; %s names another.')->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, connection: string, table_prefix: string, template: string, archive: array{max_bytes: int, headings: array<string, string>}} $config */
        $builder->setParameter('phil_press_kit.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        $services->set('phil_press_kit.clock', Clock::class)->factory(Clock::get(...));

        if ('memory' === $config['store']) {
            $services->set(InMemoryPressKitStore::class);
            $services->alias(PressKitStore::class, InMemoryPressKitStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalPressKitStore::class)->args([$connection, $config['table_prefix']]);
            $services->alias(PressKitStore::class, DbalPressKitStore::class)->public();

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $services->set(PressKitSchemaListener::class)
                    ->args([$connection, $config['table_prefix']])
                    ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            }
        }

        $services->set(PressKits::class)
            ->args([new Reference(PressKitStore::class), new Reference('phil_press_kit.clock'), new Reference(KitFiles::class)])
            ->public();

        $services->set(MediaLibraryKitFiles::class)->args([new Reference(MediaRepository::class), new Reference(MediaLibrary::class)]);
        $services->alias(KitFiles::class, MediaLibraryKitFiles::class);

        $services->set(PressKitText::class)->args([$config['archive']['headings']]);
        $services->set(PressKitArchive::class)
            ->args([new Reference(KitFiles::class), new Reference(PressKitText::class), $config['archive']['max_bytes']])
            ->public();

        $services->set(PressKitController::class)
            ->args([new Reference(PressKits::class), new Reference(PressKitArchive::class), new Reference(KitFiles::class), new Reference('twig'), $config['template']])
            ->tag('controller.service_arguments')
            ->public();
    }
}
