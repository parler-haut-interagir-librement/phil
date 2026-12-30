<?php

declare(strict_types=1);

namespace Phil\ConventionBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\CalendarBundle\Application\Calendar;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineEventRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineVenueRepository;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\ConventionBundle\Application\Frab\FrabExport;
use Phil\ConventionBundle\Application\Import\ProgrammeImport;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Application\ProgrammeCalendar;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Contract\PublishedSessions;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionPurchases;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionRefunds;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionSellables;
use Phil\ConventionBundle\Infrastructure\Doctrine\DbalProgrammeStore;
use Phil\ConventionBundle\Infrastructure\Doctrine\ProgrammeSchemaListener;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A convention programme on the calendar bundle: rooms and their tables, slots, sessions with seats per table, sign-ups
 * of players and game masters, waiting lists, and conflicts of rooms and people found by phil/reservation; paid seats
 * sold by phil/commerce-bundle when it is registered, programmes imported from other platforms, and the frab export.
 *
 * ```yaml
 * phil_convention:
 *     store: doctrine
 *     connection: default
 *     lock_factory: lock.factory
 *     public_names: App\Convention\ConsentedNames
 *     calendar:
 *         tags: ['Convention']
 *     commerce:
 *         tax_category: convention_seat
 * ```
 */
final class PhilConventionBundle extends AbstractBundle
{
    /**
     * The factory FrameworkBundle registers when `framework.lock` is configured.
     */
    public const string DEFAULT_LOCK_FACTORY = 'lock.factory';

    /**
     * The dispatcher FrameworkBundle registers; without it, nothing is told.
     */
    public const string EVENT_DISPATCHER = 'event_dispatcher';

    #[Override]
    protected string $extensionAlias = 'phil_convention';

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
                    ->info('Where the programme is kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('clock')
                    ->info('The service of the PSR-20 clock that dates the sign-ups; null for the clock of Symfony.')
                    ->defaultNull()
                ->end()
                ->scalarNode('lock_factory')
                    ->info('The service of the LockFactory the sign-ups and the scheduling run under, never null: without locks, two people can take the last seat. FrameworkBundle registers the default one with framework.lock; its store must be shared by every server.')
                    ->defaultValue(self::DEFAULT_LOCK_FACTORY)
                    ->validate()
                        ->ifEmpty()
                        ->thenInvalid('The sign-ups run under locks: name the service of a LockFactory, or configure framework.lock.')
                    ->end()
                ->end()
                ->scalarNode('public_names')
                    ->info('The service of the PublicNames that gives the game masters their name in the frab export; null to list none.')
                    ->defaultNull()
                ->end()
                ->arrayNode('commerce')
                    ->info('Sells the seats of the paid sessions through phil/commerce-bundle, when it is registered.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('tax_category')
                            ->info('The tax category of a seat, which the tax rate resolver of commerce maps to a rate.')
                            ->cannotBeEmpty()
                            ->defaultValue('convention_seat')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('calendar')
                    ->info('Publishes the sessions as events of phil/calendar-bundle, which must then be registered.')
                    ->canBeDisabled()
                    ->children()
                        ->arrayNode('tags')
                            ->info('The tags of the events published.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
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
        /** @var array{enabled: bool, store: 'doctrine'|'memory', connection: string, clock: string|null, lock_factory: string, public_names: string|null, commerce: array{tax_category: string}, calendar: array{enabled: bool, tags: list<string>}} $config */
        $builder->setParameter('phil_convention.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryProgrammeStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(ProgrammeStore::class, InMemoryProgrammeStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalProgrammeStore::class)->args([$connection]);
            $services->alias(ProgrammeStore::class, DbalProgrammeStore::class)->public();

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $services->set(ProgrammeSchemaListener::class)
                    ->args([$connection])
                    ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            }
        }

        if (null === $config['clock']) {
            $services->set('phil_convention.clock', Clock::class)->factory(Clock::get(...));
        } else {
            $services->alias('phil_convention.clock', $config['clock']);
        }

        $store = new Reference(ProgrammeStore::class);
        $events = new Reference(self::EVENT_DISPATCHER, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $published = new Reference(PublishedSessions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $services->set(Programme::class)->args([$store, new Reference('phil_convention.clock'), new Reference($config['lock_factory']), $events, $published])->public();
        $services->set(ProgrammeImport::class)->args([new Reference(Programme::class), $store])->public();
        $services->set(FrabExport::class)
            ->args([$store, null === $config['public_names'] ? null : new Reference($config['public_names'])])
            ->public();

        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        if (class_exists(OrderPurchased::class) && \is_array($bundles) && \array_key_exists('PhilCommerceBundle', $bundles)) {
            $programme = new Reference(Programme::class);
            $services->set(SessionSellables::class)
                ->args([$programme, $config['commerce']['tax_category']])
                ->tag('phil_commerce.sellable_resolver');
            $services->set(SessionPurchases::class)
                ->args([new Reference(OrderRepository::class), $programme])
                ->tag('kernel.event_listener', ['event' => OrderPurchased::class, 'method' => '__invoke']);
            $services->set(SessionRefunds::class)
                ->args([$programme])
                ->tag('kernel.event_listener', ['event' => OrderRefunded::class, 'method' => '__invoke']);
        }

        if ($config['calendar']['enabled']) {
            $services->set(ProgrammeCalendar::class)
                ->args([$store, new Reference(Calendar::class), new Reference(DoctrineEventRepository::class), new Reference(DoctrineVenueRepository::class), $config['calendar']['tags']])
                ->public();
            $services->alias(PublishedSessions::class, ProgrammeCalendar::class);
        }
    }
}
