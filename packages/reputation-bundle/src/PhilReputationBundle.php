<?php

declare(strict_types=1);

namespace Phil\ReputationBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use LogicException;
use Override;
use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\QaBundle\Integration\Reputation\ReputationRecognitions;
use Phil\Reputation\Contract\ReputationStoreInterface;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\Reputation\Exception\ReputationExceptionInterface;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationMetric;
use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\Contract\CurrentMemberInterface;
use Phil\ReputationBundle\Application\Contract\LedgerTransactionInterface;
use Phil\ReputationBundle\Application\Contract\MemberLocksInterface;
use Phil\ReputationBundle\Application\Contract\SerialVotesInterface;
use Phil\ReputationBundle\Application\Contract\SubjectDirectoryInterface;
use Phil\ReputationBundle\Application\HeldEvents;
use Phil\ReputationBundle\Application\Histories;
use Phil\ReputationBundle\Application\NoMemberLocks;
use Phil\ReputationBundle\Application\NoSerialVotes;
use Phil\ReputationBundle\Application\NoSubjects;
use Phil\ReputationBundle\Application\NoTransaction;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Application\Standings;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalLedgerTransaction;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalReputationStore;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationSchemaListener;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationTables;
use Phil\ReputationBundle\Infrastructure\EventListener\ForgetCachedStanding;
use Phil\ReputationBundle\Infrastructure\Http\HistoryController;
use Phil\ReputationBundle\Infrastructure\Http\MemberController;
use Phil\ReputationBundle\Infrastructure\Http\SerialVotesController;
use Phil\ReputationBundle\Infrastructure\Lock\SymfonyMemberLocks;
use Phil\ReputationBundle\Infrastructure\Moderation\ReportSerialVoting;
use Phil\ReputationBundle\Infrastructure\Privacy\ReputationPrivacy;
use Phil\ReputationBundle\Infrastructure\Qa\SerializedRecognitions;
use Phil\ReputationBundle\Infrastructure\Security\CurrentMember;
use Phil\ReputationBundle\Infrastructure\Security\ReputationVoter;
use Phil\ReputationBundle\Infrastructure\TrustLevels\EvaluateTrustLevel;
use Phil\ReputationBundle\Infrastructure\TrustLevels\ReputationActivitySource;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Lock\LockFactory;

/**
 * The reputation of phil/reputation in a Symfony application: the rules from configuration, the ledger in Doctrine, its
 * changes under a lock per member, the member's private page and those of the moderators, and the links to
 * phil/trust-levels-bundle, phil/moderation-bundle, phil/qa-bundle and phil/privacy-bundle.
 */
final class PhilReputationBundle extends AbstractBundle
{
    private const string DEFAULT_LOCK_FACTORY = 'lock.factory';

    private const string DEFAULT_CACHE_POOL = 'cache.app';

    #[Override]
    protected string $extensionAlias = 'phil_reputation';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->canBeDisabled()
            ->children()
                ->variableNode('rules')
                    ->info('The rules, in the format of ReputationRules::fromArray(); the default rules when null.')
                    ->defaultNull()
                    ->validate()->always($this->rules(...))->end()
                ->end()
                ->enumNode('store')
                    ->info('Where the ledger is kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the table.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table_prefix')
                    ->info('The prefix of the table, <prefix>entry.')
                    ->defaultValue(ReputationTables::DEFAULT_PREFIX)
                    ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(ReputationTables::PREFIX_PATTERN, $prefix))->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.')->end()
                ->end()
                ->scalarNode('subjects')
                    ->info('The service, a SubjectDirectoryInterface, that says which contributions a reader may see; every one is hidden when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('lock')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('factory')
                            ->info('The service, a Symfony LockFactory, of the lock per member; no lock when null, or when the default one is missing.')
                            ->defaultValue(self::DEFAULT_LOCK_FACTORY)
                        ->end()
                        ->floatNode('ttl')
                            ->info('Seconds a lock lasts when its process dies before releasing it.')
                            ->min(1.0)
                            ->defaultValue(30.0)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('cache')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('pool')
                            ->info('The cache pool of the standings; no cache when null, or when the default one is missing.')
                            ->defaultValue(self::DEFAULT_CACHE_POOL)
                        ->end()
                        ->integerNode('ttl')
                            ->info('Seconds a standing is kept at most.')
                            ->min(1)
                            ->max(86_400)
                            ->defaultValue(300)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('pages')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The template the pages extend, filling its blocks "title" and "content".')
                            ->cannotBeEmpty()
                            ->defaultValue('@PhilReputation/layout.html.twig')
                        ->end()
                        ->scalarNode('current_member')
                            ->info('The service, a CurrentMemberInterface, that names the signed-in member; the user identifier of the security token when null.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('moderator_role')
                            ->info('The role that reads the reputation of members and corrects it.')
                            ->cannotBeEmpty()
                            ->defaultValue('ROLE_MODERATOR')
                        ->end()
                        ->integerNode('history')
                            ->info('How many lines of a history the pages show.')
                            ->min(1)
                            ->max(Reputation::MAX_HISTORY)
                            ->defaultValue(50)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('trust_levels')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Gives phil/trust-levels-bundle, when installed, the reputation as a metric, and evaluates a member whose points moved.')
                            ->defaultTrue()
                        ->end()
                        ->scalarNode('metric')
                            ->info('The name of the metric in the ladder.')
                            ->defaultValue(ReputationMetric::DEFAULT_METRIC)
                            ->validate()->ifTrue(static fn (mixed $name): bool => !\is_string($name) || 1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $name))->thenInvalid('A metric is a lowercase letter then up to 63 lowercase letters, digits or "_"; %s is not.')->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('moderation')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('target_type')
                            ->info('The target type of the members in phil/moderation-bundle, under which serial voting is reported; no report when null.')
                            ->defaultNull()
                            ->validate()->ifTrue(static fn (mixed $type): bool => null !== $type && (!\is_string($type) || 1 !== preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $type)))->thenInvalid('A target type is a lowercase letter then up to 63 lowercase letters, digits, dots, hyphens or "_"; %s is not.')->end()
                        ->end()
                        ->scalarNode('reason')
                            ->info("The reason of those reports, one of the moderation's catalogue.")
                            ->cannotBeEmpty()
                            ->defaultValue('other')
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
        /** @var array{enabled: bool, rules: ?array<array-key, mixed>, store: string, connection: string, table_prefix: string, subjects: ?string, lock: array{factory: ?string, ttl: float}, cache: array{pool: ?string, ttl: int}, pages: array{enabled: bool, layout: string, current_member: ?string, moderator_role: string, history: int}, trust_levels: array{enabled: bool, metric: string}, moderation: array{target_type: ?string, reason: string}, privacy: array{enabled: bool}} $config */
        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $clock = new Reference('phil_reputation.clock');

        $services->set('phil_reputation.clock', Clock::class)->factory(Clock::get(...));

        $rules = $services->set(ReputationRules::class)->public();
        null === $config['rules']
            ? $rules->factory([ReputationRules::class, 'default'])
            : $rules->factory([ReputationRules::class, 'fromArray'])->args([$config['rules']]);

        $this->store($config['store'], $config['connection'], $config['table_prefix'], $services);

        $services->set(HeldEvents::class)->args([new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $services->set(Reputation::class)
            ->args([new Reference(ReputationRules::class), new Reference(ReputationStoreInterface::class), $clock, new Reference(HeldEvents::class)])
            ->public();
        $services->set(Standings::class)
            ->args([new Reference(Reputation::class), $clock, $this->optional($config['cache']['pool'], self::DEFAULT_CACHE_POOL), $config['cache']['ttl']])
            ->public();

        if (null !== $config['lock']['factory'] && class_exists(LockFactory::class)) {
            $services->set(SymfonyMemberLocks::class)->args([$this->optional($config['lock']['factory'], self::DEFAULT_LOCK_FACTORY), $config['lock']['ttl']]);
            $services->alias(MemberLocksInterface::class, SymfonyMemberLocks::class);
        } else {
            $services->set(NoMemberLocks::class);
            $services->alias(MemberLocksInterface::class, NoMemberLocks::class);
        }

        $services->set(Recognitions::class)
            ->args([new Reference(ReputationRules::class), new Reference(ReputationStoreInterface::class), $clock, new Reference(MemberLocksInterface::class), new Reference(LedgerTransactionInterface::class), new Reference(Standings::class), new Reference(HeldEvents::class)])
            ->public();

        if (null === $config['subjects']) {
            $services->set(NoSubjects::class);
        }

        $services->alias(SubjectDirectoryInterface::class, $config['subjects'] ?? NoSubjects::class);
        $services->set(Histories::class)
            ->args([new Reference(Reputation::class), new Reference(SubjectDirectoryInterface::class)])
            ->public();

        $services->set(ForgetCachedStanding::class)
            ->args([new Reference(Standings::class)])
            ->tag('kernel.event_listener', ['event' => ReputationChanged::class, 'priority' => 100]);

        if ($config['pages']['enabled']) {
            if (!$this->hasBundle($builder, 'PhilUxKitBundle')) {
                throw new LogicException('The pages draw with the recipes of phil/ux-kit-bundle: register Phil\UxKitBundle\PhilUxKitBundle.');
            }

            $this->pages($config['pages'], $services);
        }

        if ($config['trust_levels']['enabled'] && $this->hasBundle($builder, 'PhilTrustLevelsBundle')) {
            $services->set(ReputationActivitySource::class)
                ->decorate(ActivitySourceInterface::class, invalidBehavior: ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
                ->args([new Reference('.inner'), new Reference(Standings::class), $config['trust_levels']['metric']]);
            $services->set(EvaluateTrustLevel::class)
                ->args([
                    new Reference(Evaluations::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    new Reference('messenger.default_bus', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                ])
                ->tag('kernel.event_listener', ['event' => ReputationChanged::class]);
        }

        if (null !== $config['moderation']['target_type']) {
            if (!class_exists(TargetReference::class)) {
                throw new LogicException('phil_reputation.moderation.target_type needs phil/moderation-bundle: composer require phil/moderation-bundle.');
            }

            $services->set(ReportSerialVoting::class)
                ->args([new Reference(Reports::class), new Reference('translator'), $config['moderation']['target_type'], $config['moderation']['reason'], '%kernel.default_locale%', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
                ->tag('kernel.event_listener', ['event' => SerialVotingDetected::class]);
        }

        if ($this->hasBundle($builder, 'PhilQaBundle')) {
            $services->set(SerializedRecognitions::class)
                ->decorate(ReputationRecognitions::class, invalidBehavior: ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
                ->args([new Reference('.inner'), new Reference(MemberLocksInterface::class), new Reference(LedgerTransactionInterface::class), new Reference(Standings::class), new Reference(HeldEvents::class)]);
        }

        if ($config['privacy']['enabled'] && 'doctrine' === $config['store'] && interface_exists(PersonalDataEraser::class)) {
            $services->set(ReputationPrivacy::class)
                ->args([new Reference(DbalReputationStore::class), new Reference(Recognitions::class), $config['table_prefix']])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }

    private function store(string $store, string $connection, string $prefix, ServicesConfigurator $services): void
    {
        if ('memory' === $store) {
            $services->set(InMemoryReputationStore::class);
            $services->alias(ReputationStoreInterface::class, InMemoryReputationStore::class)->public();
            $services->set(NoTransaction::class);
            $services->alias(LedgerTransactionInterface::class, NoTransaction::class);
            $services->set(NoSerialVotes::class);
            $services->alias(SerialVotesInterface::class, NoSerialVotes::class);

            return;
        }

        $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
        $services->set(DbalReputationStore::class)->args([$reference, $prefix]);
        $services->alias(ReputationStoreInterface::class, DbalReputationStore::class)->public();
        $services->alias(SerialVotesInterface::class, DbalReputationStore::class);
        $services->set(DbalLedgerTransaction::class)->args([$reference]);
        $services->alias(LedgerTransactionInterface::class, DbalLedgerTransaction::class);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(ReputationSchemaListener::class)
                ->args([$reference, $prefix])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    /**
     * @param array{enabled: bool, layout: string, current_member: ?string, moderator_role: string, history: int} $pages
     */
    private function pages(array $pages, ServicesConfigurator $services): void
    {
        $current = new Reference(CurrentMemberInterface::class);
        $access = new Reference('security.authorization_checker');
        $twig = new Reference('twig');

        if (null === $pages['current_member']) {
            $services->set(CurrentMember::class)->args([new Reference('security.token_storage')]);
        }

        $services->alias(CurrentMemberInterface::class, $pages['current_member'] ?? CurrentMember::class);
        $services->set(ReputationVoter::class)
            ->args([new Reference('security.access.decision_manager'), $current, $pages['moderator_role']])
            ->tag('security.voter');
        $services->set(HistoryController::class)
            ->args([new Reference(Standings::class), new Reference(Histories::class), new Reference(ReputationRules::class), $current, $twig, $pages['layout'], $pages['history']])
            ->tag('controller.service_arguments')
            ->public();
        $services->set(SerialVotesController::class)
            ->args([new Reference(SerialVotesInterface::class), $access, $twig, $pages['layout']])
            ->tag('controller.service_arguments')
            ->public();
        $services->set(MemberController::class)
            ->args([new Reference(Recognitions::class), new Reference(Standings::class), new Reference(Histories::class), $current, $access, new Reference('security.csrf.token_manager'), $twig, new Reference('router'), $pages['layout'], $pages['history']])
            ->tag('controller.service_arguments')
            ->public();
    }

    /**
     * A service named in the configuration must exist; the one named by default may be missing.
     */
    private function optional(?string $service, string $default): ?Reference
    {
        if (null === $service) {
            return null;
        }

        return new Reference($service, $service === $default ? ContainerInterface::NULL_ON_INVALID_REFERENCE : ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE);
    }

    private function hasBundle(ContainerBuilder $builder, string $name): bool
    {
        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        return \is_array($bundles) && \array_key_exists($name, $bundles);
    }

    /**
     * Reads the rules as the library does, so that a wrong rule stops the build of the container, not a request.
     *
     * @return array<array-key, mixed>|null
     */
    private function rules(mixed $rules): ?array
    {
        if (null === $rules) {
            return null;
        }

        if (!\is_array($rules)) {
            throw new InvalidConfigurationException('The rules are a map in the format of ReputationRules::fromArray(), or null for the default rules.');
        }

        try {
            ReputationRules::fromArray($rules);
        } catch (ReputationExceptionInterface $reputationException) {
            throw new InvalidConfigurationException($reputationException->getMessage(), previous: $reputationException);
        }

        return $rules;
    }
}
