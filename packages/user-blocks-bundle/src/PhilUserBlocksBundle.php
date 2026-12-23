<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle;

use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\Contract\SeversOnBlockInterface;
use Phil\UserBlocksBundle\Application\InstanceAwareUserBlocksStore;
use Phil\UserBlocksBundle\Application\InstanceBlocks;
use Phil\UserBlocksBundle\Application\Message\PurgeExpiredRestrictions;
use Phil\UserBlocksBundle\Infrastructure\Console\InstanceBlocksCommand;
use Phil\UserBlocksBundle\Infrastructure\Console\PurgeCommand;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalInstanceBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalUserBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksSchemaListener;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use Phil\UserBlocksBundle\Infrastructure\EventListener\SeverOnBlock;
use Phil\UserBlocksBundle\Infrastructure\Http\SettingsController;
use Phil\UserBlocksBundle\Infrastructure\Memory\InMemoryInstanceBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Messenger\PurgeExpiredRestrictionsHandler;
use Phil\UserBlocksBundle\Infrastructure\Privacy\UserBlocksPrivacy;
use Phil\UserBlocksBundle\Infrastructure\Scheduler\UserBlocksSchedule;
use Phil\UserBlocksBundle\Infrastructure\Security\CurrentMember;
use Phil\UserBlocksBundle\Infrastructure\Twig\UserBlocksExtension;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;
use Twig\Attribute\AsTwigFunction;

/**
 * The measures and keyword filters of phil/user-blocks in a Symfony application: the `UserBlocks` service every feature
 * asks, its store in two Doctrine DBAL tables added to the schema the ORM generates, the ended measures purged by
 * message, command and schedule, and the export and the erasure of phil/privacy-bundle; the measures of the instance,
 * which each member may lift for themselves; the member's settings page, the checks of templates, and the features
 * told to undo a follow once a member blocks another.
 *
 * ```yaml
 * phil_user_blocks:
 *     store: doctrine                # or "memory" for tests
 *     purge:
 *         schedule: { enabled: true, every: '1 day', time: '04:00' }
 * ```
 */
final class PhilUserBlocksBundle extends AbstractBundle
{
    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/D';

    #[Override]
    protected string $extensionAlias = 'phil_user_blocks';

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
                    ->info('Where the measures and the keyword filters are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table_prefix')
                    ->info('The prefix of the two tables, <prefix>restriction and <prefix>filter.')
                    ->defaultValue(UserBlocksTables::DEFAULT_PREFIX)
                    ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(UserBlocksTables::PREFIX_PATTERN, $prefix))->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.')->end()
                ->end()
                ->arrayNode('purge')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('schedule')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('every')
                                    ->info('The period of the purge of the ended measures and filters, such as "1 day" or "6 hours".')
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
                ->arrayNode('instance')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Counts the measures of the instance, kept in the same store, as measures every member holds unless they lift one.')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('settings')
                    ->info("The member's settings page, which needs SecurityBundle, TwigBundle and the routes of the bundle imported.")
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The template the settings page extends, filling its blocks "title" and "main".')
                            ->cannotBeEmpty()
                            ->defaultValue('@PhilUserBlocks/layout.html.twig')
                        ->end()
                        ->scalarNode('current_member')
                            ->info('The service, a CurrentMemberInterface, that names the signed-in member; when null, the user identifier of the security token.')
                            ->defaultNull()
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
        /** @var array{enabled: bool, store: string, connection: string, table_prefix: string, purge: array{schedule: array{enabled: bool, every: string, time: string}}, instance: array{enabled: bool}, settings: array{enabled: bool, layout: string, current_member: ?string}, privacy: array{enabled: bool}} $config */
        $builder->setParameter('phil_user_blocks.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        $services->set('phil_user_blocks.clock', Clock::class)->factory(Clock::get(...));

        $this->store($config['store'], $config['connection'], $config['table_prefix'], $container);
        $instance = $config['instance']['enabled'];

        if ($instance) {
            $services->set(InstanceBlocks::class)
                ->args([new Reference(InstanceBlocksStoreInterface::class), new Reference('phil_user_blocks.clock')])
                ->public();
            $services->set(InstanceAwareUserBlocksStore::class)
                ->args([new Reference(UserBlocksStoreInterface::class), new Reference(InstanceBlocksStoreInterface::class)]);
        }

        $services->set(UserBlocks::class)
            ->args([
                new Reference($instance ? InstanceAwareUserBlocksStore::class : UserBlocksStoreInterface::class),
                new Reference('phil_user_blocks.clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->public();

        if (interface_exists(MessageBusInterface::class)) {
            $services->set(PurgeExpiredRestrictionsHandler::class)
                ->args([new Reference(UserBlocks::class)])
                ->tag('messenger.message_handler', ['handles' => PurgeExpiredRestrictions::class]);
        }

        if ($config['purge']['schedule']['enabled'] && interface_exists(ScheduleProviderInterface::class)) {
            $services->set(UserBlocksSchedule::class)
                ->args([$config['purge']['schedule']['every'], $config['purge']['schedule']['time']])
                ->tag('scheduler.schedule_provider', ['name' => UserBlocksSchedule::NAME]);
        }

        if (class_exists(Command::class)) {
            $services->set(PurgeCommand::class)
                ->args([new Reference(UserBlocks::class)])
                ->tag('console.command', ['command' => 'phil:user-blocks:purge', 'description' => 'Removes the measures and keyword filters that ended']);

            if ($instance) {
                $services->set(InstanceBlocksCommand::class)
                    ->args([new Reference(InstanceBlocks::class)])
                    ->tag('console.command', ['command' => 'phil:user-blocks:instance', 'description' => 'Lists, takes or removes the measures of the instance, which each member may lift for themselves']);
            }
        }

        $builder->registerForAutoconfiguration(SeversOnBlockInterface::class)->addTag(SeverOnBlock::TAG);
        $services->set(SeverOnBlock::class)
            ->args([new TaggedIteratorArgument(SeverOnBlock::TAG)])
            ->tag('kernel.event_listener', ['event' => RestrictionAdded::class]);

        if (class_exists(AsTwigFunction::class)) {
            $services->set(UserBlocksExtension::class)
                ->args([new Reference(UserBlocks::class)])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime')
                ->tag('kernel.reset', ['method' => 'reset']);
        }

        if ($config['settings']['enabled'] && class_exists(Request::class) && interface_exists(CsrfTokenManagerInterface::class) && interface_exists(TokenStorageInterface::class) && class_exists(AsTwigFunction::class)) {
            if (null === $config['settings']['current_member']) {
                $services->set(CurrentMember::class)->args([new Reference('security.token_storage')]);
            }

            $services->alias(CurrentMemberInterface::class, $config['settings']['current_member'] ?? CurrentMember::class);
            $services->set(SettingsController::class)
                ->args([
                    new Reference(UserBlocks::class),
                    new Reference(UserBlocksStoreInterface::class),
                    new Reference('phil_user_blocks.clock'),
                    new Reference(CurrentMemberInterface::class),
                    new Reference('security.csrf.token_manager'),
                    new Reference('twig'),
                    new Reference('router'),
                    $config['settings']['layout'],
                    $instance ? new Reference(InstanceBlocks::class) : null,
                ])
                ->tag('controller.service_arguments')
                ->public();
        }

        if ($config['privacy']['enabled'] && 'doctrine' === $config['store'] && interface_exists(PersonalDataEraser::class)) {
            // The lifts of a member outlive the option "instance": their store is always read.
            $services->set(UserBlocksPrivacy::class)
                ->args([new Reference(UserBlocksStoreInterface::class), $config['table_prefix'], new Reference(InstanceBlocksStoreInterface::class)])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }

    private function store(string $store, string $connection, string $prefix, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ('memory' === $store) {
            $services->set(InMemoryUserBlocksStore::class);
            $services->alias(UserBlocksStoreInterface::class, InMemoryUserBlocksStore::class)->public();
            $services->set(InMemoryInstanceBlocksStore::class);
            $services->alias(InstanceBlocksStoreInterface::class, InMemoryInstanceBlocksStore::class)->public();

            return;
        }

        $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
        $services->set(DbalUserBlocksStore::class)->args([$reference, $prefix]);
        $services->alias(UserBlocksStoreInterface::class, DbalUserBlocksStore::class)->public();
        $services->set(DbalInstanceBlocksStore::class)->args([$reference, $prefix]);
        $services->alias(InstanceBlocksStoreInterface::class, DbalInstanceBlocksStore::class)->public();

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(UserBlocksSchemaListener::class)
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
