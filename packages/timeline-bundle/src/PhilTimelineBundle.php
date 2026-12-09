<?php

declare(strict_types=1);

namespace Phil\TimelineBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\TimelineBundle\Application\Chronology;
use Phil\TimelineBundle\Application\DateWriter;
use Phil\TimelineBundle\Application\StoredEntries;
use Phil\TimelineBundle\Application\Texts;
use Phil\TimelineBundle\Application\TimelineCatalog;
use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\Exception\TimelineExceptionInterface;
use Phil\TimelineBundle\Infrastructure\Memory\InMemoryEntryStore;
use Phil\TimelineBundle\Integration\Doctrine\DbalEntryStore;
use Phil\TimelineBundle\Integration\Doctrine\TimelineSchemaListener;
use Phil\TimelineBundle\Integration\Doctrine\TimelineTables;
use Phil\TimelineBundle\Integration\Twig\ChronicleExtension;
use Phil\TimelineBundle\Integration\Twig\TimelineExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Attribute\AsTwigFunction;

/**
 * Timelines of dated content: entries from sources, put in order by imprecise dates, gathered by era and by thread,
 * written as ordered lists, and told by place in the chronicle view.
 *
 * ```yaml
 * phil_timeline:
 *     store: doctrine
 *     chronicle: true
 *     timelines:
 *         career:
 *             title: 'Career'
 *             sources: [entered]
 *             threads: { work: 'Work', talks: 'Talks' }
 *             eras:
 *                 - { id: studies, title: 'Studies', start: '1994', end: '1999' }
 * ```
 */
final class PhilTimelineBundle extends AbstractBundle
{
    public const string SOURCE_TAG = 'phil_timeline.source';

    #[Override]
    protected string $extensionAlias = 'phil_timeline';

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
                    ->info('Where the entries written by hand are kept: "doctrine", "memory" for tests, or "none" for timelines read only from sources of the application.')
                    ->values(['none', 'doctrine', 'memory'])
                    ->defaultValue('none')
                ->end()
                ->scalarNode('connection')
                    ->info('The DBAL connection of the "doctrine" store.')
                    ->defaultValue('default')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('table_prefix')
                    ->info('The prefix of the table of the "doctrine" store: a lowercase letter then up to 39 lowercase letters, digits or "_".')
                    ->defaultValue(TimelineTables::DEFAULT_PREFIX)
                ->end()
                ->booleanNode('chronicle')
                    ->info('Registers the chronicle view, a timeline told by place, and its Twig functions.')
                    ->defaultFalse()
                ->end()
                ->arrayNode('timelines')
                    ->info('The timelines, by name: a lowercase letter, then up to 63 lowercase letters, digits, "_" or "-".')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('title')->isRequired()->cannotBeEmpty()->end()
                            ->arrayNode('sources')
                                ->info('The names of the sources its entries come from: "entered" for the entries the store keeps.')
                                ->requiresAtLeastOneElement()
                                ->scalarPrototype()->end()
                                ->defaultValue([StoredEntries::NAME])
                            ->end()
                            ->integerNode('max_entries')
                                ->info('The most entries it shows, from 1 to 10,000; each source is read up to one entry more.')
                                ->defaultValue(500)
                            ->end()
                            ->arrayNode('threads')
                                ->info('Its threads, identifier and label, in the order they are shown.')
                                ->useAttributeAsKey('id')
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('eras')
                                ->info('Its eras: identifier, title, start, end (null while it lasts), thread (null for every thread).')
                                ->arrayPrototype()
                                    ->children()
                                        ->scalarNode('id')->isRequired()->end()
                                        ->scalarNode('title')->isRequired()->end()
                                        ->scalarNode('start')->isRequired()->end()
                                        ->scalarNode('end')->defaultNull()->end()
                                        ->scalarNode('thread')->defaultNull()->end()
                                    ->end()
                                ->end()
                            ->end()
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
        /** @var array{enabled: bool, store: 'none'|'doctrine'|'memory', connection: string, table_prefix: string, chronicle: bool, timelines: array<string, array{title: string, sources: list<string>, max_entries: int, threads: array<array-key, string>, eras: list<array{id: string, title: string, start: string, end: ?string, thread: ?string}>}>} $config */
        $builder->setParameter('phil_timeline.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $this->check($config['timelines'], $config['store'], $config['table_prefix']);
        $builder->registerForAutoconfiguration(EntrySourceInterface::class)->addTag(self::SOURCE_TAG);
        $services = $container->services();
        $services->set(TimelineCatalog::class)
            ->factory(TimelineCatalog::fromConfig(...))
            ->args([$config['timelines']])
            ->public();
        $services->set(Chronology::class)
            ->args([new Reference(TimelineCatalog::class), new TaggedIteratorArgument(self::SOURCE_TAG)])
            ->public();
        $services->set(Texts::class)
            ->args([new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $services->set(DateWriter::class)
            ->args([new Reference(Texts::class)])
            ->public();

        if ('none' !== $config['store']) {
            $this->store('memory' === $config['store'], $config['connection'], $config['table_prefix'], $container);
        }

        if (class_exists(AsTwigFunction::class)) {
            $services->set(TimelineExtension::class)
                ->args([new Reference(Chronology::class), new Reference(DateWriter::class), new Reference(Texts::class)])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');

            if ($config['chronicle']) {
                $services->set(ChronicleExtension::class)
                    ->args([new Reference(Chronology::class)])
                    ->tag('twig.attribute_extension')
                    ->tag('twig.runtime');
            }
        }
    }

    /**
     * Reads the timelines as the catalog will, so that a wrong timeline stops the build of the container, not the
     * first page that shows it.
     *
     * @param array<array-key, array{title: string, sources: list<string>, max_entries: int, threads: array<array-key, string>, eras: list<array{id: string, title: string, start: string, end: ?string, thread: ?string}>}> $timelines
     */
    private function check(array $timelines, string $store, string $prefix): void
    {
        try {
            TimelineCatalog::fromConfig($timelines);
        } catch (TimelineExceptionInterface $timelineException) {
            throw new InvalidConfigurationException('phil_timeline.timelines: '.$timelineException->getMessage(), previous: $timelineException);
        }

        foreach ($timelines as $name => $timeline) {
            if ('none' === $store && \in_array(StoredEntries::NAME, $timeline['sources'], true)) {
                throw new InvalidConfigurationException(\sprintf('The timeline "%s" reads the source "entered", the entries the store keeps: set phil_timeline.store to "doctrine" or "memory", or name other sources.', $name));
            }
        }

        if ('doctrine' === $store && 1 !== preg_match(TimelineTables::PREFIX_PATTERN, $prefix)) {
            throw new InvalidConfigurationException('phil_timeline.table_prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".');
        }
    }

    private function store(bool $memory, string $connection, string $prefix, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ($memory) {
            $services->set(InMemoryEntryStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(EntryStoreInterface::class, InMemoryEntryStore::class)->public();
        } else {
            $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
            $services->set(DbalEntryStore::class)->args([$reference, $prefix]);
            $services->alias(EntryStoreInterface::class, DbalEntryStore::class)->public();

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $services->set(TimelineSchemaListener::class)
                    ->args([$reference, $prefix])
                    ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
            }
        }

        $services->set(StoredEntries::class)
            ->args([new Reference(EntryStoreInterface::class)])
            ->tag(self::SOURCE_TAG);
    }
}
