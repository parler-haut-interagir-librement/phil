<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle;

use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\ModerationBundle\Application\Contract\TrustedHiders;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TrustLevels\Contract\PseudonymStoreInterface;
use Phil\TrustLevels\Contract\TrustStoreInterface;
use Phil\TrustLevels\Event\TrustLevelChanged;
use Phil\TrustLevels\Exception\TrustLevelsExceptionInterface;
use Phil\TrustLevels\InMemoryPseudonymStore;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\Pseudonyms;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Phil\TrustLevelsBundle\Application\Message\EvaluateAllMembers;
use Phil\TrustLevelsBundle\Application\Message\EvaluateMember;
use Phil\TrustLevelsBundle\Application\NoActivitySource;
use Phil\TrustLevelsBundle\Application\NoMemberLocks;
use Phil\TrustLevelsBundle\Infrastructure\Console\EvaluateCommand;
use Phil\TrustLevelsBundle\Infrastructure\DependencyInjection\TrustLevelsPass;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalPseudonymStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalTrustStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustSchemaListener;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;
use Phil\TrustLevelsBundle\Infrastructure\Lock\SymfonyMemberLocks;
use Phil\TrustLevelsBundle\Infrastructure\Messenger\EvaluateAllMembersHandler;
use Phil\TrustLevelsBundle\Infrastructure\Messenger\EvaluateMemberHandler;
use Phil\TrustLevelsBundle\Infrastructure\Moderation\TrustLevelsTrustedHiders;
use Phil\TrustLevelsBundle\Infrastructure\Notifications\TrustChangeNotifier;
use Phil\TrustLevelsBundle\Infrastructure\Privacy\TrustLevelsPrivacy;
use Phil\TrustLevelsBundle\Infrastructure\Scheduler\TrustLevelsSchedule;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Throwable;

/**
 * The trust levels of phil/trust-levels in a Symfony application: the ladder from configuration, the levels and the
 * pseudonyms in Doctrine, evaluations by message, command and schedule under a lock per member, the trusted hiders of
 * phil/moderation-bundle, the export and the erasure of phil/privacy-bundle, and the notices of
 * phil/notifications-bundle.
 *
 * ```yaml
 * phil_trust_levels:
 *     ladder: ~                      # the default ladder, or the format of TrustLadder::fromArray()
 *     evaluation:
 *         activity_source: App\Trust\ActivitySource
 *         schedule: { enabled: true, every: '1 day', time: '03:00' }
 *     pseudonyms:
 *         key: '%env(TRUST_PSEUDONYMS_KEY)%'
 * ```
 */
final class PhilTrustLevelsBundle extends AbstractBundle
{
    private const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/D';

    #[Override]
    protected string $extensionAlias = 'phil_trust_levels';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->variableNode('ladder')
                    ->info('The ladder in the format of TrustLadder::fromArray(): levels, privileges, newcomer_period, grace; the default ladder when null.')
                    ->defaultNull()
                    ->validate()->always($this->ladder(...))->end()
                ->end()
                ->enumNode('store')
                    ->info('Where the levels and the pseudonyms are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table_prefix')
                    ->info('The prefix of the two tables, <prefix>member and <prefix>pseudonym.')
                    ->defaultValue(TrustTables::DEFAULT_PREFIX)
                    ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(TrustTables::PREFIX_PATTERN, $prefix))->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.')->end()
                ->end()
                ->arrayNode('evaluation')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('activity_source')
                            ->info('The service, an ActivitySourceInterface, that measures the members; evaluations change nothing when null.')
                            ->defaultNull()
                        ->end()
                        ->integerNode('batch')
                            ->info('How many members a page of the activity source holds.')
                            ->min(1)
                            ->max(Evaluations::MAX_BATCH)
                            ->defaultValue(500)
                        ->end()
                        ->arrayNode('schedule')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('every')
                                    ->info('The period of the evaluation of every member, such as "1 day" or "12 hours".')
                                    ->defaultValue('1 day')
                                    ->validate()->ifTrue(static fn (mixed $every): bool => !self::isPeriod($every))->thenInvalid('The period is a positive relative time, such as "1 day" or "12 hours"; %s is not.')->end()
                                ->end()
                                ->scalarNode('time')
                                    ->info('The UTC time of day, HH:MM, the first run starts at.')
                                    ->defaultValue('03:00')
                                    ->validate()->ifTrue(static fn (mixed $time): bool => !\is_string($time) || 1 !== preg_match(self::TIME, $time))->thenInvalid('The time is HH:MM, in UTC; %s is not.')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('lock')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('factory')
                            ->info('The service, a Symfony LockFactory, of the lock per member; the changes run without a lock when null or missing.')
                            ->defaultValue('lock.factory')
                        ->end()
                        ->floatNode('ttl')
                            ->info('Seconds a lock lasts when its process dies before releasing it.')
                            ->min(1.0)
                            ->defaultValue(30.0)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('pseudonyms')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('key')
                            ->info('The key of at least 32 bytes the pseudonyms are drawn with, from the secrets vault; no pseudonyms when null.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('privilege')
                            ->info('The privilege that opens pseudonyms.')
                            ->defaultValue(Privilege::PSEUDONYM)
                            ->validate()->ifTrue(static fn (mixed $name): bool => !self::isName($name))->thenInvalid('A privilege is a lowercase letter then up to 63 lowercase letters, digits or "_"; %s is not.')->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('moderation')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Gives phil/moderation-bundle, when installed, the members trusted to hide a content.')
                            ->defaultTrue()
                        ->end()
                        ->scalarNode('privilege')
                            ->info('The privilege that lets a member hide a content until the moderation reviews it.')
                            ->defaultValue(Privilege::HIDE_CONTENT)
                            ->validate()->ifTrue(static fn (mixed $name): bool => !self::isName($name))->thenInvalid('A privilege is a lowercase letter then up to 63 lowercase letters, digits or "_"; %s is not.')->end()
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
                ->arrayNode('notifications')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Tells a member through phil/notifications-bundle, when installed, that their level rose or fell.')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('scheduler')) {
            $builder->prependExtensionConfig('scheduler', ['schedules' => [TrustLevelsSchedule::NAME => ['stateful' => true, 'process_only_last_missed_run' => true]]]);
        }

        if ($builder->hasExtension('phil_notifications') && class_exists(Notifications::class)) {
            $container->extension('phil_notifications', ['types' => TrustChangeNotifier::types()]);
        }
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new TrustLevelsPass());
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, ladder: ?array<array-key, mixed>, store: string, connection: string, table_prefix: string, evaluation: array{activity_source: ?string, batch: int, schedule: array{enabled: bool, every: string, time: string}}, lock: array{factory: ?string, ttl: float}, pseudonyms: array{key: ?string, privilege: string}, moderation: array{enabled: bool, privilege: string}, privacy: array{enabled: bool}, notifications: array{enabled: bool}} $config */
        $builder->setParameter('phil_trust_levels.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $clock = new Reference('phil_trust_levels.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_trust_levels.clock', Clock::class)->factory(Clock::get(...));

        $ladder = $services->set(TrustLadder::class)->public();
        null === $config['ladder']
            ? $ladder->factory([TrustLadder::class, 'default'])
            : $ladder->factory([TrustLadder::class, 'fromArray'])->args([$config['ladder']]);

        $this->stores($config['store'], $config['connection'], $config['table_prefix'], $container);

        $services->set(TrustLevels::class)
            ->args([new Reference(TrustLadder::class), new Reference(TrustStoreInterface::class), $clock, $events])
            ->public();

        if (null !== $config['pseudonyms']['key']) {
            $services->set(Pseudonyms::class)
                ->args([new Reference(TrustLevels::class), new Reference(PseudonymStoreInterface::class), $config['pseudonyms']['key'], $clock, $events, $config['pseudonyms']['privilege']])
                ->public();
        }

        if (null === $config['evaluation']['activity_source']) {
            $services->set(NoActivitySource::class);
            $services->alias(ActivitySourceInterface::class, NoActivitySource::class)->public();
        } else {
            $services->alias(ActivitySourceInterface::class, $config['evaluation']['activity_source'])->public();
        }

        if (null !== $config['lock']['factory'] && class_exists(LockFactory::class)) {
            $builder->setParameter(TrustLevelsPass::LOCK_FACTORY, $config['lock']['factory']);
            $services->set(SymfonyMemberLocks::class)->args([new Reference($config['lock']['factory']), $config['lock']['ttl']]);
            $services->alias(MemberLocksInterface::class, SymfonyMemberLocks::class)->public();
        } else {
            $services->set(NoMemberLocks::class);
            $services->alias(MemberLocksInterface::class, NoMemberLocks::class)->public();
        }

        $services->set(Evaluations::class)
            ->args([new Reference(TrustLevels::class), new Reference(ActivitySourceInterface::class), new Reference(MemberLocksInterface::class)])
            ->public();

        if (interface_exists(MessageBusInterface::class)) {
            $services->set(EvaluateMemberHandler::class)
                ->args([new Reference(Evaluations::class)])
                ->tag('messenger.message_handler', ['handles' => EvaluateMember::class]);
            $services->set(EvaluateAllMembersHandler::class)
                ->args([new Reference(Evaluations::class), new Reference(MessageBusInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), $config['evaluation']['batch']])
                ->tag('messenger.message_handler', ['handles' => EvaluateAllMembers::class]);
        }

        if ($config['evaluation']['schedule']['enabled'] && interface_exists(ScheduleProviderInterface::class)) {
            $services->set(TrustLevelsSchedule::class)
                ->args([$config['evaluation']['schedule']['every'], $config['evaluation']['schedule']['time']])
                ->tag('scheduler.schedule_provider', ['name' => TrustLevelsSchedule::NAME]);
        }

        if (class_exists(Command::class)) {
            $services->set(EvaluateCommand::class)
                ->args([new Reference(Evaluations::class)])
                ->tag('console.command', ['command' => 'phil:trust-levels:evaluate', 'description' => 'Evaluates the trust level of the members named, or of every member']);
        }

        if ($config['moderation']['enabled'] && interface_exists(TrustedHiders::class)) {
            $services->set(TrustLevelsTrustedHiders::class)
                ->args([new Reference(TrustLevels::class), $config['moderation']['privilege']]);
        }

        if ($config['privacy']['enabled'] && 'doctrine' === $config['store'] && interface_exists(PersonalDataEraser::class)) {
            $services->set(TrustLevelsPrivacy::class)
                ->args([new Reference(DbalTrustStore::class), new Reference(DbalPseudonymStore::class), new Reference(MemberLocksInterface::class), $config['table_prefix']])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }

        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        if ($config['notifications']['enabled'] && class_exists(Notifications::class) && \is_array($bundles) && \array_key_exists('PhilNotificationsBundle', $bundles)) {
            $services->set(TrustChangeNotifier::class)
                ->args([new Reference(Notifications::class)])
                ->tag('kernel.event_listener', ['event' => TrustLevelChanged::class]);
        }
    }

    private function stores(string $store, string $connection, string $prefix, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ('memory' === $store) {
            $services->set(InMemoryTrustStore::class);
            $services->set(InMemoryPseudonymStore::class);
            $services->alias(TrustStoreInterface::class, InMemoryTrustStore::class)->public();
            $services->alias(PseudonymStoreInterface::class, InMemoryPseudonymStore::class)->public();

            return;
        }

        $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
        $services->set(DbalTrustStore::class)->args([$reference, $prefix]);
        $services->set(DbalPseudonymStore::class)->args([$reference, $prefix]);
        $services->alias(TrustStoreInterface::class, DbalTrustStore::class)->public();
        $services->alias(PseudonymStoreInterface::class, DbalPseudonymStore::class)->public();

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(TrustSchemaListener::class)
                ->args([$reference, $prefix])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    /**
     * Checks a ladder written in the configuration as the library reads it, so that a wrong ladder stops the build
     * of the container, not the first request.
     *
     * @return array<array-key, mixed>|null
     */
    private function ladder(mixed $ladder): ?array
    {
        if (null === $ladder) {
            return null;
        }

        if (!\is_array($ladder)) {
            throw new InvalidConfigurationException('The ladder is a map in the format of TrustLadder::fromArray(), or null for the default ladder.');
        }

        try {
            TrustLadder::fromArray($ladder);
        } catch (TrustLevelsExceptionInterface $trustLevelsException) {
            throw new InvalidConfigurationException($trustLevelsException->getMessage(), previous: $trustLevelsException);
        }

        return $ladder;
    }

    private static function isName(mixed $name): bool
    {
        return \is_string($name) && 1 === preg_match(self::NAME, $name);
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
