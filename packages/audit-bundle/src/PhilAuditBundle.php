<?php

declare(strict_types=1);

namespace Phil\AuditBundle;

use Doctrine\ORM\Event\OnFlushEventArgs;
use LogicException;
use Override;
use Phil\AuditBundle\Application\Anchoring;
use Phil\AuditBundle\Application\AuditLog;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\ChainStatus;
use Phil\AuditBundle\Application\Contract\ActorResolver;
use Phil\AuditBundle\Application\Contract\AuditNotifier;
use Phil\AuditBundle\Application\Contract\ImpersonatorResolver;
use Phil\AuditBundle\Application\Contract\TenantScope;
use Phil\AuditBundle\Application\Contract\TransactionScope;
use Phil\AuditBundle\Application\DashboardFeed;
use Phil\AuditBundle\Application\Message\AuditRecorded;
use Phil\AuditBundle\Application\Purging;
use Phil\AuditBundle\Application\TrailVerification;
use Phil\AuditBundle\Domain\Chain\Purge;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Domain\Contract\AuditLogReader;
use Phil\AuditBundle\Domain\Read\AuditQuery;
use Phil\AuditBundle\Infrastructure\Anchor\JsonLinesAnchorStore;
use Phil\AuditBundle\Infrastructure\Console\AnchorCommand;
use Phil\AuditBundle\Infrastructure\Console\ConsoleAuditListener;
use Phil\AuditBundle\Infrastructure\Console\FeedCommand;
use Phil\AuditBundle\Infrastructure\Console\PurgeCommand;
use Phil\AuditBundle\Infrastructure\Console\VerifyCommand;
use Phil\AuditBundle\Infrastructure\DependencyInjection\ContextPass;
use Phil\AuditBundle\Infrastructure\Doctrine\AuditSchemaListener;
use Phil\AuditBundle\Infrastructure\Doctrine\DbalAuditLogReader;
use Phil\AuditBundle\Infrastructure\Doctrine\DbalAuditRowRepository;
use Phil\AuditBundle\Infrastructure\Doctrine\DbalFeedCheckpoints;
use Phil\AuditBundle\Infrastructure\Doctrine\DbalSegmentPurger;
use Phil\AuditBundle\Infrastructure\Doctrine\EntityChangeListener;
use Phil\AuditBundle\Infrastructure\Export\JsonLinesFactExporter;
use Phil\AuditBundle\Infrastructure\Export\OtlpLogExporter;
use Phil\AuditBundle\Infrastructure\Messenger\FeedOnRecorded;
use Phil\AuditBundle\Infrastructure\Messenger\MessengerAuditListener;
use Phil\AuditBundle\Infrastructure\Messenger\MessengerAuditNotifier;
use Phil\AuditBundle\Infrastructure\Privacy\AuditPrivacy;
use Phil\AuditBundle\Infrastructure\Profiler\AuditDataCollector;
use Phil\AuditBundle\Infrastructure\Security\SecurityActorResolver;
use Phil\AuditBundle\Infrastructure\Security\SecurityAuditListener;
use Phil\AuditBundle\Infrastructure\Security\SecurityImpersonatorResolver;
use Phil\AuditBundle\Infrastructure\Tenancy\TenancyTenantScope;
use Phil\AuditBundle\Infrastructure\Transaction\TransactionIds;
use Phil\AuditBundle\Infrastructure\Workflow\WorkflowAuditListener;
use Phil\Ddd\Exception\InvalidValue;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use ReflectionClass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * An append-only, hash-chained audit trail that stays compatible with erasure: rows chained per segment in a table
 * of a Doctrine connection, indexed by their facts and read a page at a time, anchored outside the database, and
 * verified by a command that fails loudly.
 *
 * ```yaml
 * phil_audit:
 *     connection: default                     # null: the application gives its own AuditRowRepository
 *     serializer: App\Audit\FrozenSerializer  # the application's frozen CanonicalSerializer
 *     anchor_writer: App\Audit\ObjectLockAnchors
 *     anchor_reader: App\Audit\ObjectLockAnchors
 *     # or, for development only: anchor_file: '%kernel.project_dir%/var/audit-anchors.jsonl'
 *     dispatch_bus: messenger.bus.default     # each recorded row dispatched as an AuditRecorded message
 *     workflow_segment: workflow              # each transition of an Auditable subject recorded there
 *     site_segments: true                     # each tenant's rows in a chain of its own
 *     transaction_id: true                    # the rows of one request, message or command linked together
 *     sources:                                # events recorded by the bundle, each behind its key
 *         doctrine: { segment: entities, ignore: [updatedAt], personal_values: App\Audit\PersonalValues, personal_values_eraser: App\Audit\PersonalValues }
 *         security: { segment: security }
 *         console: { segment: console, exclude: ['app:heartbeat'] }
 *         messenger: { segment: messages, exclude: ['App\Message\Ping'] }
 *     privacy: { account_type: account }      # the requests of phil/privacy-bundle, when it is installed
 *     purge:                                  # segments older than the retention removed whole, anchors kept
 *         older_than: P7Y
 *         segment: audit.purges               # the service segment each purge is recorded in
 *         connection: audit_purge             # an account that may delete; the trail's connection when null
 *     feed:                                   # the facts sent to dashboards, identifiers only
 *         json_lines: '%kernel.logs_dir%/audit-facts.jsonl'
 *         json_lines_mode: '0640'             # created so, read by the collector's group; '0600' by default
 *         # or otlp: { endpoint: 'https://collector.internal:4318/v1/logs', service_name: shop }
 *         # or exporter: App\Audit\MyFactExporter
 * ```
 *
 * @phpstan-type SourcesConfig array{doctrine: array{enabled: bool, segment: string, ignore: list<string>, personal_values: ?string, personal_values_eraser: ?string}, security: array{enabled: bool, segment: string}, console: array{enabled: bool, segment: string, exclude: list<string>}, messenger: array{enabled: bool, segment: string, exclude: list<class-string>}}
 * @phpstan-type PrivacyConfig array{enabled: bool, account_type: string}
 * @phpstan-type PurgeConfig array{enabled: bool, older_than: ?string, segment: string, connection: ?string}
 * @phpstan-type FeedConfig array{name: string, batch: int, exporter: ?string, json_lines: ?string, json_lines_mode: '0600'|'0640'|'0660', otlp: array{endpoint: ?string, service_name: string, headers: array<string, string>, http_client: string}, checkpoints: ?string}
 */
final class PhilAuditBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_audit';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('connection')
                    ->info("The Doctrine connection of the trail's table; null, the application gives its own AuditRowRepository and wires the services.")
                    ->defaultValue('default')
                ->end()
                ->scalarNode('serializer')
                    ->info('Service id of the frozen CanonicalSerializer rows are written with; null, no AuditTrail is registered.')
                    ->defaultNull()
                ->end()
                ->scalarNode('anchor_writer')
                    ->info('Service id of the AnchorWriter, to append-only storage; null, no anchoring job is registered.')
                    ->defaultNull()
                ->end()
                ->scalarNode('anchor_reader')
                    ->info('Service id of the AnchorReader verification reads the anchors back with; null, the chain is verified without them.')
                    ->defaultNull()
                ->end()
                ->scalarNode('anchor_file')
                    ->info('A file anchors are appended to, as reader and writer: for development only, unless it lives on WORM storage.')
                    ->defaultNull()
                ->end()
                ->scalarNode('dispatch_bus')
                    ->info('Service id of a Messenger bus each recorded row is dispatched on, as an AuditRecorded message carrying its place only; null, nothing is dispatched.')
                    ->defaultNull()
                ->end()
                ->scalarNode('workflow_segment')
                    ->info('The segment the completed transitions of Auditable workflow subjects are recorded in; null, transitions are not recorded. Needs a serializer.')
                    ->defaultNull()
                ->end()
                ->booleanNode('site_segments')
                    ->info("Whether the rows of each tenant go to a segment of that tenant's own, chained, anchored and verified on its own.")
                    ->defaultFalse()
                ->end()
                ->booleanNode('transaction_id')
                    ->info('Whether each event carries, in its payload, the random identifier of the request, message or command it belongs to.')
                    ->defaultFalse()
                ->end()
                ->arrayNode('sources')
                    ->info('Events the bundle records by itself, each behind its own key; each needs a serializer.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('doctrine')
                            ->info('The changes of Auditable entities, once a flush succeeds.')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('segment')->defaultValue('entities')->cannotBeEmpty()->end()
                                ->arrayNode('ignore')->info('Fields left out of every entity, beside those marked #[AuditIgnore].')->scalarPrototype()->end()->end()
                                ->scalarNode('personal_values')->info('Service id of the PersonalValueKeeper the salts of #[AuditPersonal] fields go to; null, they are dropped.')->defaultNull()->end()
                                ->scalarNode('personal_values_eraser')->info('Service id of the PersonalValueEraser an erasure request of phil/privacy-bundle calls; null, the rows are reported as surviving.')->defaultNull()->end()
                            ->end()
                        ->end()
                        ->arrayNode('security')
                            ->info('Logins, failed logins, logouts and switches of user.')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('segment')->defaultValue('security')->cannotBeEmpty()->end()
                            ->end()
                        ->end()
                        ->arrayNode('console')
                            ->info('The end of each console command, with its exit code.')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('segment')->defaultValue('console')->cannotBeEmpty()->end()
                                ->arrayNode('exclude')->info('Names of commands not recorded.')->scalarPrototype()->end()->end()
                            ->end()
                        ->end()
                        ->arrayNode('messenger')
                            ->info('Messages sent, handled and failed.')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('segment')->defaultValue('messages')->cannotBeEmpty()->end()
                                ->arrayNode('exclude')->info('Message classes not recorded, with their subclasses.')->scalarPrototype()->end()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('privacy')
                    ->info("The trail's part of the access and erasure requests of phil/privacy-bundle, when it is installed.")
                    ->canBeDisabled()
                    ->children()
                        ->scalarNode('account_type')
                            ->info("The subject type of the rows about a person's account.")
                            ->defaultValue(SecurityAuditListener::ACCOUNT)
                            ->validate()
                                ->ifTrue(static function (mixed $type): bool {
                                    try {
                                        Subject::assertType(\is_string($type) ? $type : '');
                                    } catch (InvalidValue) {
                                        return true;
                                    }

                                    return false;
                                })
                                ->thenInvalid('%s is not a subject type.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('purge')
                    ->info('The purge of the segments whose last row is older than the retention, each removed whole once anchored; needs a serializer and an anchor reader.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('older_than')
                            ->info('The retention, an ISO 8601 duration above zero such as P7Y; null, phil:audit:purge asks for --older-than.')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static function (mixed $duration): bool {
                                    try {
                                        Purge::retention(\is_string($duration) ? $duration : '');
                                    } catch (InvalidValue) {
                                        return true;
                                    }

                                    return false;
                                })
                                ->thenInvalid('A retention is an ISO 8601 duration above zero, such as P7Y; %s is not.')
                            ->end()
                        ->end()
                        ->scalarNode('segment')
                            ->info('The service segment each purge is recorded in, before its rows are removed; never purged, and read by verification.')
                            ->defaultValue('audit.purges')
                            ->validate()
                                ->ifTrue(static fn (mixed $segment): bool => !\is_string($segment) || 1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $segment))
                                ->thenInvalid('A segment is 1 to 64 lower-case letters, digits, ".", "_" or "-"; %s is not.')
                            ->end()
                        ->end()
                        ->scalarNode('connection')
                            ->info("The Doctrine connection rows are deleted through, whose account may delete; null, the trail's.")
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('feed')
                    ->info('The facts of the trail — identifiers, never a payload — sent to dashboards through one exporter.')
                    ->addDefaultsIfNotSet()
                    ->validate()
                        ->ifTrue(static fn (array $feed): bool => \count(array_filter([$feed['exporter'] ?? null, $feed['json_lines'] ?? null, \is_array($feed['otlp'] ?? null) ? $feed['otlp']['endpoint'] ?? null : null], static fn (mixed $value): bool => null !== $value)) > 1)
                        ->thenInvalid('The feed has one exporter: set exporter, json_lines or otlp.endpoint, not several.')
                    ->end()
                    ->children()
                        ->scalarNode('name')->info("The feed's name, the key of its places.")->defaultValue('dashboards')->cannotBeEmpty()->end()
                        ->integerNode('batch')->info('The rows read and sent at once.')->defaultValue(DashboardFeed::DEFAULT_BATCH)->min(1)->max(AuditQuery::MAX_LIMIT)->end()
                        ->scalarNode('exporter')->info('Service id of a FactExporter of the application.')->defaultNull()->end()
                        ->scalarNode('json_lines')->info('A file — or a php:// stream — the facts are appended to, one JSON line each.')->defaultNull()->end()
                        ->enumNode('json_lines_mode')->info("The mode the json_lines file is created with, quoted; a file found open to more is not written to. '0640' for a collector that reads it through its group.")->values(['0600', '0640', '0660'])->defaultValue('0600')->end()
                        ->arrayNode('otlp')
                            ->info('An OpenTelemetry collector the facts are sent to as log records, by OTLP over HTTP and JSON.')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('endpoint')->info("The collector's logs endpoint, such as https://collector.internal:4318/v1/logs, read by phil/url: a host name of two labels at least, or localhost.")->defaultNull()->end()
                                ->scalarNode('service_name')->info('The service.name of the resource.')->defaultValue('symfony')->cannotBeEmpty()->end()
                                ->arrayNode('headers')->info('Headers sent with every request.')->useAttributeAsKey('name')->scalarPrototype()->end()->end()
                                ->scalarNode('http_client')->info('Service id of the HTTP client.')->defaultValue('http_client')->cannotBeEmpty()->end()
                            ->end()
                        ->end()
                        ->scalarNode('checkpoints')->info("Service id of the FeedCheckpoints; null, a table of the trail's connection.")->defaultNull()->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ContextPass());
    }

    /**
     * Without DoctrineBundle, the application gives its own repository.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('doctrine')) {
            $builder->prependExtensionConfig('phil_audit', ['connection' => null]);
        }
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{connection: ?string, serializer: ?string, anchor_writer: ?string, anchor_reader: ?string, anchor_file: ?string, dispatch_bus: ?string, workflow_segment: ?string, site_segments: bool, transaction_id: bool, sources: SourcesConfig, privacy: PrivacyConfig, purge: PurgeConfig, feed: FeedConfig} $config */
        $services = $container->services();
        $clock = new Reference('clock');
        $port = new ReflectionClass(DbalAuditRowRepository::class)->getInterfaceNames()[0];

        // Without a connection, the application gives its own AuditRowRepository and wires the services over it.
        if (null === $config['connection']) {
            return;
        }

        $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
        $services->set(DbalAuditRowRepository::class)->args([$connection]);
        $services->alias($port, DbalAuditRowRepository::class)->public();
        $services->set(AuditSchemaListener::class)
            ->args([$connection])
            ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);

        $writer = $config['anchor_writer'];
        $reader = $config['anchor_reader'];

        if (null !== $config['anchor_file']) {
            $services->set(JsonLinesAnchorStore::class)->args([$config['anchor_file']]);
            $writer ??= JsonLinesAnchorStore::class;
            $reader ??= JsonLinesAnchorStore::class;
        }

        $this->registerContext($config['dispatch_bus'], $container);

        if (null !== $config['serializer']) {
            $services->set(AuditTrail::class)
                ->args([new Reference($port), new Reference($config['serializer']), $clock, $this->optional(TenantScope::class), $this->notifier($builder, $container), $config['site_segments'], $this->optional(TransactionScope::class), $this->optional(ImpersonatorResolver::class)])
                ->public();
        }

        $this->registerWorkflow($config['workflow_segment'], null !== $config['serializer'], $container);
        $this->registerTransactions($config['transaction_id'], $container);
        $this->registerSources($config['sources'], null !== $config['serializer'], $container);

        $services->set(TrailVerification::class)
            ->args([new Reference($port), null === $reader ? null : new Reference($reader), $config['purge']['segment']])
            ->public();
        $services->set(DbalAuditLogReader::class)->args([$connection]);
        $services->alias(AuditLogReader::class, DbalAuditLogReader::class);
        $services->set(AuditLog::class)->args([new Reference(AuditLogReader::class), $this->optional(TenantScope::class)])->public();
        $services->set(ChainStatus::class)->args([new Reference($port), new Reference(TrailVerification::class), $this->optional(TenantScope::class)])->public();

        if ($config['privacy']['enabled'] && interface_exists(PersonalDataEraser::class)) {
            $eraser = $config['sources']['doctrine']['personal_values_eraser'];
            $services->set(AuditPrivacy::class)
                ->args([new Reference(AuditLogReader::class), $config['privacy']['account_type'], null === $eraser ? null : new Reference($eraser)])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }

        $this->registerFeed($config['feed'], $connection, null !== $config['dispatch_bus'], $container);

        if (null !== $writer) {
            $services->set(Anchoring::class)->args([new Reference($port), new Reference($writer)])->public();
        }

        if (class_exists(Command::class)) {
            $services->set(VerifyCommand::class)->args([new Reference(TrailVerification::class)])->tag('console.command');

            if (null !== $writer) {
                $services->set(AnchorCommand::class)->args([new Reference(Anchoring::class), $clock])->tag('console.command');
            }
        }

        $this->registerPurge($config['purge'], $config['connection'], null !== $config['serializer'], $reader, $container);
    }

    /**
     * The trail's notifier: in debug, the profiler's collector, which passes each row on to the application's notifier;
     * `ContextPass` puts the application's back when no profiler collects.
     */
    private function notifier(ContainerBuilder $builder, ContainerConfigurator $container): Reference
    {
        if (!class_exists(DataCollector::class) || !$builder->hasParameter('kernel.debug') || true !== $builder->getParameter('kernel.debug')) {
            return $this->optional(AuditNotifier::class);
        }

        $container->services()->set(AuditDataCollector::class)
            ->args([$this->optional(AuditNotifier::class)])
            ->tag('data_collector', ['template' => AuditDataCollector::TEMPLATE, 'id' => AuditDataCollector::NAME]);

        return new Reference(AuditDataCollector::class);
    }

    /**
     * The purge, when enabled: its deleting adapter on its own connection, the service, and its command.
     *
     * @param PurgeConfig $purge
     */
    private function registerPurge(array $purge, string $trailConnection, bool $recording, ?string $reader, ContainerConfigurator $container): void
    {
        if (!$purge['enabled']) {
            return;
        }

        if (!$recording) {
            throw new LogicException('phil_audit.purge records each purge through the AuditTrail: set phil_audit.serializer too.');
        }

        if (null === $reader) {
            throw new LogicException('phil_audit.purge removes only what an anchor holds: set phil_audit.anchor_reader or phil_audit.anchor_file too.');
        }

        $services = $container->services();
        $services->set(DbalSegmentPurger::class)->args([new Reference(\sprintf('doctrine.dbal.%s_connection', $purge['connection'] ?? $trailConnection))]);
        $services->set(Purging::class)
            ->args([new Reference(new ReflectionClass(DbalAuditRowRepository::class)->getInterfaceNames()[0]), new Reference(DbalSegmentPurger::class), new Reference($reader), new Reference(AuditTrail::class), new Reference('clock'), $purge['segment']])
            ->public();

        if (class_exists(Command::class)) {
            $services->set(PurgeCommand::class)->args([new Reference(Purging::class), new Reference('clock'), $purge['older_than']])->tag('console.command');
        }
    }

    /**
     * What the trail reads of its context, each registered when the component or the bundle it reads is installed —
     * `ContextPass` removes it when that bundle is not registered —, and aliased to its port unless the application
     * aliased its own: the Messenger bus rows are dispatched on, the tenant of `phil/tenancy-bundle`, and the account
     * of the Security component with the one that switched to it.
     *
     * @param string|null $bus the `dispatch_bus` key
     */
    private function registerContext(?string $bus, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if (null !== $bus) {
            $services->set(MessengerAuditNotifier::class)->args([new Reference($bus)]);
            $services->alias(AuditNotifier::class, MessengerAuditNotifier::class);
        }

        if (class_exists(TenantContext::class)) {
            $services->set(TenancyTenantScope::class)->args([new Reference(TenantContext::class)]);
            $services->alias(TenantScope::class, TenancyTenantScope::class);
        }

        if (interface_exists(TokenStorageInterface::class)) {
            $services->set(SecurityActorResolver::class)->args([new Reference('security.token_storage')]);
            $services->alias(ActorResolver::class, SecurityActorResolver::class);
            $services->set(SecurityImpersonatorResolver::class)->args([new Reference('security.token_storage')]);
            $services->alias(ImpersonatorResolver::class, SecurityImpersonatorResolver::class);
        }
    }

    /**
     * The feed to the dashboards, when an exporter is configured: the exporter, its places, the service, its command,
     * and — when rows are dispatched — the handler that feeds after each row.
     *
     * @param FeedConfig $feed
     */
    private function registerFeed(array $feed, Reference $connection, bool $dispatched, ContainerConfigurator $container): void
    {
        $services = $container->services();
        $exporter = $feed['exporter'];

        if (null !== $feed['json_lines']) {
            $services->set(JsonLinesFactExporter::class)->args([$feed['json_lines'], \intval($feed['json_lines_mode'], 8)]);
            $exporter = JsonLinesFactExporter::class;
        }

        if (null !== $feed['otlp']['endpoint']) {
            if (!class_exists(Url::class)) {
                throw new LogicException('phil_audit.feed.otlp reads its endpoint with phil/url: composer require phil/url.');
            }

            // Checked as the container compiles, rather than at the first batch.
            try {
                OtlpLogExporter::endpoint($feed['otlp']['endpoint']);
            } catch (InvalidUrl $invalidUrl) {
                throw new InvalidConfigurationException(\sprintf('phil_audit.feed.otlp.endpoint: %s', $invalidUrl->getMessage()), $invalidUrl->getCode(), previous: $invalidUrl);
            }

            $services->set(OtlpLogExporter::class)->args([new Reference($feed['otlp']['http_client']), $feed['otlp']['endpoint'], $feed['otlp']['service_name'], $feed['otlp']['headers'], '$logger' => new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
            $exporter = OtlpLogExporter::class;
        }

        if (null === $exporter) {
            return;
        }

        $checkpoints = $feed['checkpoints'];

        if (null === $checkpoints) {
            $services->set(DbalFeedCheckpoints::class)->args([$connection]);
            $checkpoints = DbalFeedCheckpoints::class;
        }

        $services->set(DashboardFeed::class)
            ->args([new Reference(new ReflectionClass(DbalAuditRowRepository::class)->getInterfaceNames()[0]), new Reference($exporter), new Reference($checkpoints), $feed['name'], $feed['batch']])
            ->public();

        if (class_exists(Command::class)) {
            $services->set(FeedCommand::class)->args([new Reference(DashboardFeed::class)])->tag('console.command');
        }

        if ($dispatched) {
            $services->set(FeedOnRecorded::class)->args([new Reference(DashboardFeed::class)])->tag('messenger.message_handler', ['handles' => AuditRecorded::class]);
        }
    }

    /**
     * @param string|null $segment the `workflow_segment` key
     */
    private function registerWorkflow(?string $segment, bool $recording, ContainerConfigurator $container): void
    {
        if (null === $segment) {
            return;
        }

        if (!$recording) {
            throw new LogicException('phil_audit.workflow_segment records transitions through the AuditTrail: set phil_audit.serializer too.');
        }

        $container->services()->set(WorkflowAuditListener::class)
            ->args([new Reference(AuditTrail::class), $segment, $this->optional(ActorResolver::class)])
            ->tag('kernel.event_listener', ['event' => 'workflow.completed']);
    }

    /**
     * The unit of work of each event: opened before any other listener of a request, a command or a message handled by
     * a worker, closed after every other one; a message sent to a transport is stamped with it, before the messenger
     * source records the sending.
     */
    private function registerTransactions(bool $enabled, ContainerConfigurator $container): void
    {
        if (!$enabled) {
            return;
        }

        $services = $container->services();
        $services->set(TransactionIds::class)
            ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onRequest', 'priority' => 4096])
            ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'end', 'priority' => -4096])
            ->tag('kernel.event_listener', ['event' => 'console.command', 'method' => 'begin', 'priority' => 4096])
            ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'end', 'priority' => -4096])
            ->tag('kernel.event_listener', ['event' => SendMessageToTransportsEvent::class, 'method' => 'onSend', 'priority' => 4096])
            ->tag('kernel.event_listener', ['event' => WorkerMessageReceivedEvent::class, 'method' => 'onReceived', 'priority' => 4096])
            ->tag('kernel.event_listener', ['event' => WorkerMessageHandledEvent::class, 'method' => 'end', 'priority' => -4096])
            ->tag('kernel.event_listener', ['event' => WorkerMessageFailedEvent::class, 'method' => 'end', 'priority' => -4096])
            ->tag('kernel.reset', ['method' => 'reset']);
        $services->alias(TransactionScope::class, TransactionIds::class);
    }

    /**
     * The sources turned on, each a listener that writes through the `AuditTrail`.
     *
     * @param SourcesConfig $sources
     */
    private function registerSources(array $sources, bool $recording, ContainerConfigurator $container): void
    {
        $needs = ['doctrine' => [OnFlushEventArgs::class, 'doctrine/orm'], 'security' => [LoginSuccessEvent::class, 'symfony/security-http'], 'console' => [ConsoleTerminateEvent::class, 'symfony/console'], 'messenger' => [SendMessageToTransportsEvent::class, 'symfony/messenger']];

        foreach ($needs as $source => [$class, $package]) {
            if (!$sources[$source]['enabled']) {
                continue;
            }

            if (!$recording) {
                throw new LogicException(\sprintf('phil_audit.sources.%s records through the AuditTrail: set phil_audit.serializer too.', $source));
            }

            if (!class_exists($class)) {
                throw new LogicException(\sprintf('phil_audit.sources.%s listens to %s: composer require %s.', $source, $package, $package));
            }
        }

        $services = $container->services();
        $trail = new Reference(AuditTrail::class);
        $actors = $this->optional(ActorResolver::class);

        if ($sources['doctrine']['enabled']) {
            $keeper = $sources['doctrine']['personal_values'];
            $services->set(EntityChangeListener::class)
                ->args([$trail, $sources['doctrine']['segment'], $sources['doctrine']['ignore'], $actors, null === $keeper ? null : new Reference($keeper)])
                ->tag('doctrine.event_listener', ['event' => 'onFlush'])
                ->tag('doctrine.event_listener', ['event' => 'postFlush'])
                ->tag('kernel.reset', ['method' => 'reset']);
        }

        if ($sources['security']['enabled']) {
            $services->set(SecurityAuditListener::class)
                ->args([$trail, $sources['security']['segment']])
                ->tag('kernel.event_listener', ['event' => LoginSuccessEvent::class, 'method' => 'onLoginSuccess'])
                ->tag('kernel.event_listener', ['event' => LoginFailureEvent::class, 'method' => 'onLoginFailure'])
                ->tag('kernel.event_listener', ['event' => LogoutEvent::class, 'method' => 'onLogout'])
                ->tag('kernel.event_listener', ['event' => 'security.switch_user', 'method' => 'onSwitchUser']);
        }

        if ($sources['console']['enabled']) {
            $services->set(ConsoleAuditListener::class)
                ->args([$trail, $sources['console']['segment'], $sources['console']['exclude'], $actors])
                ->tag('kernel.event_listener', ['event' => 'console.terminate']);
        }

        if ($sources['messenger']['enabled']) {
            $services->set(MessengerAuditListener::class)
                ->args([$trail, $sources['messenger']['segment'], $sources['messenger']['exclude'], $actors])
                ->tag('kernel.event_listener', ['event' => SendMessageToTransportsEvent::class, 'method' => 'onSent'])
                ->tag('kernel.event_listener', ['event' => WorkerMessageHandledEvent::class, 'method' => 'onHandled'])
                ->tag('kernel.event_listener', ['event' => WorkerMessageFailedEvent::class, 'method' => 'onFailed']);
        }
    }

    /**
     * A reference to a port the application may leave without an implementation: `null` then.
     */
    private function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
