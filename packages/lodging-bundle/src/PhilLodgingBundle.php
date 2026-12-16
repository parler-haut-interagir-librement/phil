<?php

declare(strict_types=1);

namespace Phil\LodgingBundle;

use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Application\Contract\RoomInventory;
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Application\Message\PurgeEndedEvents;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\IntakePolicy;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Infrastructure\Console\PurgeCommand;
use Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingSchemaListener;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory;
use Phil\LodgingBundle\Infrastructure\Messenger\PurgeEndedEventsHandler;
use Phil\LodgingBundle\Infrastructure\Privacy\LodgingPrivacy;
use Phil\LodgingBundle\Infrastructure\Scheduler\LodgingSchedule;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Throwable;

/**
 * The lodging of events in a Symfony application: the `Lodging` service, its stays and beds in three Doctrine DBAL
 * tables added to the schema the ORM generates, the rooms read from the application's inventory, the purge after each
 * event by command and schedule, and the export and the erasure of phil/privacy-bundle.
 *
 * ```yaml
 * phil_lodging:
 *     store: doctrine                       # or "memory" for tests
 *     inventory: App\Lodging\HotelRooms     # a service implementing RoomInventory
 *     needs: [no_upper_bunk, step_free]     # only what the lodging acts on; none by default
 *     roommates: 3
 *     purge:
 *         after_days: 30
 *         schedule: { enabled: true, every: '1 day', time: '04:00' }
 * ```
 */
final class PhilLodgingBundle extends AbstractBundle
{
    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/D';

    #[Override]
    protected string $extensionAlias = 'phil_lodging';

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
                    ->info('Where the events, stays and beds are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table_prefix')
                    ->info('The prefix of the three tables, <prefix>event, <prefix>stay and <prefix>bed.')
                    ->defaultValue(LodgingTables::DEFAULT_PREFIX)
                    ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(LodgingTables::PREFIX_PATTERN, $prefix))->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.')->end()
                ->end()
                ->scalarNode('inventory')
                    ->info('The service implementing RoomInventory; by default an empty inventory.')
                    ->cannotBeEmpty()
                    ->defaultValue(InMemoryRoomInventory::class)
                ->end()
                ->arrayNode('needs')
                    ->info('The needs a stay may declare; none by default, so that nothing sensitive is asked without a reason.')
                    ->enumPrototype()->values(array_map(static fn (LodgingNeed $need): string => $need->value, LodgingNeed::cases()))->end()
                ->end()
                ->integerNode('roommates')
                    ->info('How many guests a stay may ask to room with; 0 asks for none.')
                    ->min(0)
                    ->max(Stay::MAX_ROOMMATES)
                    ->defaultValue(3)
                ->end()
                ->arrayNode('purge')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('after_days')
                            ->info('The days after the last day of an event its stays and beds are purged.')
                            ->min(0)
                            ->defaultValue(Lodging::DEFAULT_PURGE_AFTER_DAYS)
                        ->end()
                        ->arrayNode('schedule')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('every')
                                    ->info('The period of the purge, such as "1 day" or "6 hours".')
                                    ->defaultValue('1 day')
                                    ->validate()->ifTrue(static fn (mixed $every): bool => !self::isPeriod($every))->thenInvalid('The period is a positive relative time, such as "1 day" or "6 hours"; %s is not.')->end()
                                ->end()
                                ->scalarNode('time')
                                    ->info('The UTC time of day, HH:MM, the first run starts at.')
                                    ->defaultValue('04:00')
                                    ->validate()->ifTrue(static fn (mixed $time): bool => !\is_string($time) || 1 !== preg_match(self::TIME, $time))->thenInvalid('The time is HH:MM, in UTC; %s is not.')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('privacy')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Answers the export and the erasure of phil/privacy-bundle, when installed, for the Doctrine store.')
                            ->defaultTrue()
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
        /** @var array{enabled: bool, store: string, connection: string, table_prefix: string, inventory: string, needs: list<string>, roommates: int, purge: array{after_days: int, schedule: array{enabled: bool, every: string, time: string}}, privacy: array{enabled: bool}} $config */
        $builder->setParameter('phil_lodging.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $services->set('phil_lodging.clock', Clock::class)->factory(Clock::get(...));
        $services->set(InMemoryRoomInventory::class);
        $services->alias(RoomInventory::class, $config['inventory'])->public();
        $this->store($config['store'], $config['connection'], $config['table_prefix'], $container);

        $services->set('phil_lodging.intake_policy', IntakePolicy::class)
            ->args([array_map(LodgingNeed::from(...), $config['needs']), $config['roommates']]);

        $services->set(Lodging::class)
            ->args([
                new Reference(LodgingStore::class),
                new Reference(RoomInventory::class),
                new Reference('phil_lodging.clock'),
                new Reference('phil_lodging.intake_policy'),
                $config['purge']['after_days'],
            ])
            ->public();

        if (interface_exists(MessageBusInterface::class)) {
            $services->set(PurgeEndedEventsHandler::class)
                ->args([new Reference(Lodging::class)])
                ->tag('messenger.message_handler', ['handles' => PurgeEndedEvents::class]);
        }

        if ($config['purge']['schedule']['enabled'] && interface_exists(ScheduleProviderInterface::class)) {
            $services->set(LodgingSchedule::class)
                ->args([$config['purge']['schedule']['every'], $config['purge']['schedule']['time']])
                ->tag('scheduler.schedule_provider', ['name' => LodgingSchedule::NAME]);
        }

        if (class_exists(Command::class)) {
            $services->set(PurgeCommand::class)
                ->args([new Reference(Lodging::class)])
                ->tag('console.command', ['command' => 'phil:lodging:purge', 'description' => 'Removes the stays and beds of the events that ended']);
        }

        if ($config['privacy']['enabled'] && 'doctrine' === $config['store'] && interface_exists(PersonalDataEraser::class)) {
            $services->set(LodgingPrivacy::class)
                ->args([new Reference(DbalLodgingStore::class), [LodgingTables::stays($config['table_prefix']), LodgingTables::beds($config['table_prefix'])]])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }

    private function store(string $store, string $connection, string $prefix, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ('memory' === $store) {
            $services->set(InMemoryLodgingStore::class);
            $services->alias(LodgingStore::class, InMemoryLodgingStore::class)->public();

            return;
        }

        $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
        $services->set(DbalLodgingStore::class)->args([$reference, $prefix]);
        $services->alias(LodgingStore::class, DbalLodgingStore::class)->public();

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(LodgingSchemaListener::class)
                ->args([$reference, $prefix])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    private static function isPeriod(mixed $every): bool
    {
        try {
            $interval = \is_string($every) ? DateInterval::createFromDateString($every) : null;
        } catch (Throwable) {
            return false;
        }

        if (!$interval instanceof DateInterval) {
            return false;
        }

        $origin = new DateTimeImmutable('@0');

        return $origin->add($interval) > $origin;
    }
}
