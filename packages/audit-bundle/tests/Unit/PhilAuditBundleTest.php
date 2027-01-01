<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit;

use LogicException;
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
use Phil\AuditBundle\Domain\Contract\AuditLogReader;
use Phil\AuditBundle\Domain\Contract\AuditRowRepository;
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
use Phil\AuditBundle\PhilAuditBundle;
use Phil\TenancyBundle\Application\TenantContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

#[CoversClass(PhilAuditBundle::class)]
#[CoversClass(ContextPass::class)]
final class PhilAuditBundleTest extends TestCase
{
    public function testEveryServiceIsWired(): void
    {
        $container = $this->load(['connection' => 'audit', 'serializer' => 'app.serializer', 'anchor_writer' => 'app.anchors', 'anchor_reader' => 'app.reader']);
        $connection = new Reference('doctrine.dbal.audit_connection');
        $port = new Reference(AuditRowRepository::class);
        $clock = new Reference('clock');

        self::assertSame('phil_audit', $this->extension()->getAlias());
        self::assertEquals([$connection], $container->getDefinition(DbalAuditRowRepository::class)->getArguments());
        self::assertSame(DbalAuditRowRepository::class, (string) $container->getAlias(AuditRowRepository::class));
        self::assertTrue($container->getAlias(AuditRowRepository::class)->isPublic());
        self::assertEquals([$connection], $container->getDefinition(AuditSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'audit']], $container->getDefinition(AuditSchemaListener::class)->getTag('doctrine.event_listener'));
        $optional = static fn (string $id): Reference => new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        self::assertEquals([$port, new Reference('app.serializer'), $clock, $optional(TenantScope::class), $optional(AuditNotifier::class), false, $optional(TransactionScope::class), $optional(ImpersonatorResolver::class)], $container->getDefinition(AuditTrail::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(DbalAuditLogReader::class)->getArguments());
        self::assertSame(DbalAuditLogReader::class, (string) $container->getAlias(AuditLogReader::class));
        self::assertEquals([new Reference(AuditLogReader::class), $optional(TenantScope::class)], $container->getDefinition(AuditLog::class)->getArguments());
        self::assertEquals([$port, new Reference(TrailVerification::class), $optional(TenantScope::class)], $container->getDefinition(ChainStatus::class)->getArguments());
        self::assertEquals([new Reference(TenantContext::class)], $container->getDefinition(TenancyTenantScope::class)->getArguments());
        self::assertSame(TenancyTenantScope::class, (string) $container->getAlias(TenantScope::class));
        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(SecurityActorResolver::class)->getArguments());
        self::assertSame(SecurityActorResolver::class, (string) $container->getAlias(ActorResolver::class));
        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(SecurityImpersonatorResolver::class)->getArguments());
        self::assertSame(SecurityImpersonatorResolver::class, (string) $container->getAlias(ImpersonatorResolver::class));
        self::assertFalse($container->hasDefinition(MessengerAuditNotifier::class));
        self::assertFalse($container->hasDefinition(WorkflowAuditListener::class));
        self::assertEquals([$port, new Reference('app.reader'), 'audit.purges'], $container->getDefinition(TrailVerification::class)->getArguments());
        self::assertEquals([$port, new Reference('app.anchors')], $container->getDefinition(Anchoring::class)->getArguments());
        self::assertEquals([new Reference(Anchoring::class), $clock], $container->getDefinition(AnchorCommand::class)->getArguments());
        self::assertEquals([new Reference(TrailVerification::class)], $container->getDefinition(VerifyCommand::class)->getArguments());

        foreach ([AuditTrail::class, TrailVerification::class, Anchoring::class, AuditLog::class, ChainStatus::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }

        foreach ([AnchorCommand::class, VerifyCommand::class] as $command) {
            self::assertTrue($container->getDefinition($command)->hasTag('console.command'), $command);
        }

        self::assertFalse($container->hasDefinition(JsonLinesAnchorStore::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalAuditRowRepository::class)->getArguments());
        self::assertFalse($container->hasDefinition(AuditTrail::class));
        self::assertFalse($container->hasDefinition(Anchoring::class));
        self::assertFalse($container->hasDefinition(AnchorCommand::class));
        self::assertEquals([new Reference(AuditRowRepository::class), null, 'audit.purges'], $container->getDefinition(TrailVerification::class)->getArguments());

        $alone = $this->load(['connection' => null, 'serializer' => 'app.serializer', 'anchor_file' => '/var/anchors.jsonl']);
        self::assertSame(['service_container'], array_keys($alone->getDefinitions()));
    }

    public function testAFileOfAnchorsIsReaderAndWriter(): void
    {
        $container = $this->load(['anchor_file' => '/var/anchors.jsonl']);
        $store = new Reference(JsonLinesAnchorStore::class);

        self::assertSame(['/var/anchors.jsonl'], $container->getDefinition(JsonLinesAnchorStore::class)->getArguments());
        self::assertEquals([new Reference(AuditRowRepository::class), $store], $container->getDefinition(Anchoring::class)->getArguments());
        self::assertEquals([new Reference(AuditRowRepository::class), $store, 'audit.purges'], $container->getDefinition(TrailVerification::class)->getArguments());

        $own = $this->load(['anchor_file' => '/var/anchors.jsonl', 'anchor_writer' => 'app.anchors', 'anchor_reader' => 'app.reader']);
        self::assertEquals(new Reference('app.anchors'), $own->getDefinition(Anchoring::class)->getArgument(1));
        self::assertEquals(new Reference('app.reader'), $own->getDefinition(TrailVerification::class)->getArgument(1));
    }

    public function testRowsAreDispatchedAndTransitionsRecordedWhenConfigured(): void
    {
        $container = $this->load(['serializer' => 'app.serializer', 'dispatch_bus' => 'messenger.bus.audit', 'workflow_segment' => 'states']);

        self::assertEquals([new Reference('messenger.bus.audit')], $container->getDefinition(MessengerAuditNotifier::class)->getArguments());
        self::assertSame(MessengerAuditNotifier::class, (string) $container->getAlias(AuditNotifier::class));
        self::assertEquals([new Reference(AuditTrail::class), 'states', new Reference(ActorResolver::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(WorkflowAuditListener::class)->getArguments());
        self::assertSame([['event' => 'workflow.completed']], $container->getDefinition(WorkflowAuditListener::class)->getTag('kernel.event_listener'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('phil_audit.workflow_segment records transitions through the AuditTrail: set phil_audit.serializer too.');
        $this->load(['workflow_segment' => 'states']);
    }

    public function testTheFactsAreFedToOneExporter(): void
    {
        $port = new Reference(AuditRowRepository::class);
        $container = $this->load(['feed' => ['json_lines' => '/var/log/facts.jsonl']]);

        self::assertSame(['/var/log/facts.jsonl', 0o600], $container->getDefinition(JsonLinesFactExporter::class)->getArguments(), "The file is the owner's alone by default.");
        foreach (['0600' => 0o600, '0640' => 0o640, '0660' => 0o660] as $mode => $created) {
            self::assertSame(['/var/log/facts.jsonl', $created], $this->load(['feed' => ['json_lines' => '/var/log/facts.jsonl', 'json_lines_mode' => $mode]])->getDefinition(JsonLinesFactExporter::class)->getArguments());
        }
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalFeedCheckpoints::class)->getArguments());
        self::assertEquals([$port, new Reference(JsonLinesFactExporter::class), new Reference(DbalFeedCheckpoints::class), 'dashboards', 500], $container->getDefinition(DashboardFeed::class)->getArguments());
        self::assertTrue($container->getDefinition(DashboardFeed::class)->isPublic());
        self::assertEquals([new Reference(DashboardFeed::class)], $container->getDefinition(FeedCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(FeedCommand::class)->hasTag('console.command'));
        self::assertFalse($container->hasDefinition(FeedOnRecorded::class), 'No message, no handler.');
        self::assertFalse($container->hasDefinition(OtlpLogExporter::class));

        $otlp = $this->load(['dispatch_bus' => 'messenger.bus.audit', 'feed' => ['name' => 'siem', 'batch' => 100, 'checkpoints' => 'app.places', 'otlp' => ['endpoint' => 'https://collector.internal:4318/v1/logs', 'service_name' => 'shop', 'headers' => ['Authorization' => 'Bearer t'], 'http_client' => 'app.http']]]);
        self::assertEquals([new Reference('app.http'), 'https://collector.internal:4318/v1/logs', 'shop', ['Authorization' => 'Bearer t'], '$logger' => new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $otlp->getDefinition(OtlpLogExporter::class)->getArguments());
        self::assertEquals([$port, new Reference(OtlpLogExporter::class), new Reference('app.places'), 'siem', 100], $otlp->getDefinition(DashboardFeed::class)->getArguments());
        self::assertFalse($otlp->hasDefinition(DbalFeedCheckpoints::class));
        self::assertEquals([new Reference(DashboardFeed::class)], $otlp->getDefinition(FeedOnRecorded::class)->getArguments());
        self::assertSame([['handles' => AuditRecorded::class]], $otlp->getDefinition(FeedOnRecorded::class)->getTag('messenger.message_handler'));

        $defaults = $this->load(['feed' => ['otlp' => ['endpoint' => 'https://collector.internal/v1/logs']]]);
        self::assertEquals([new Reference('http_client'), 'https://collector.internal/v1/logs', 'symfony', [], '$logger' => new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $defaults->getDefinition(OtlpLogExporter::class)->getArguments());

        $one = $this->load(['feed' => ['json_lines' => '/var/log/facts.jsonl', 'batch' => 1]]);
        self::assertSame(1, $one->getDefinition(DashboardFeed::class)->getArgument(4));

        $own = $this->load(['feed' => ['exporter' => 'app.exporter']]);
        self::assertEquals(new Reference('app.exporter'), $own->getDefinition(DashboardFeed::class)->getArgument(1));

        $none = $this->load([]);
        self::assertFalse($none->hasDefinition(DashboardFeed::class));
        self::assertFalse($none->hasDefinition(DbalFeedCheckpoints::class));
        self::assertFalse($none->hasDefinition(FeedCommand::class));
    }

    public function testTheTrailAnswersTheRequestsOfThePrivacyBundle(): void
    {
        $privacy = $this->load([])->getDefinition(AuditPrivacy::class);
        self::assertEquals([new Reference(AuditLogReader::class), 'account', null], $privacy->getArguments());
        self::assertTrue($privacy->hasTag('phil_privacy.exporter'));
        self::assertTrue($privacy->hasTag('phil_privacy.eraser'));

        $named = $this->load(['serializer' => 'app.serializer', 'sources' => ['doctrine' => ['personal_values_eraser' => 'app.values']], 'privacy' => ['account_type' => 'member']]);
        self::assertEquals([new Reference(AuditLogReader::class), 'member', new Reference('app.values')], $named->getDefinition(AuditPrivacy::class)->getArguments());

        self::assertFalse($this->load(['privacy' => false])->hasDefinition(AuditPrivacy::class));
    }

    public function testAnAccountTypeThatIsNoSubjectTypeIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"Not a type" is not a subject type.');

        $this->load(['privacy' => ['account_type' => 'Not a type']]);
    }

    public function testTheFactsFileIsNeverCreatedOpenToEveryone(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('json_lines_mode');

        $this->load(['feed' => ['json_lines' => '/var/log/facts.jsonl', 'json_lines_mode' => '0644']]);
    }

    public function testAnEndpointPhilUrlRefusesStopsTheCompilation(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_audit.feed.otlp.endpoint: ');

        $this->load(['feed' => ['otlp' => ['endpoint' => 'https://10.0.0.7:4318/v1/logs']]]);
    }

    public function testAFeedHasOneExporter(): void
    {
        foreach ([
            ['exporter' => 'app.exporter', 'json_lines' => '/var/facts.jsonl'],
            ['json_lines' => '/var/facts.jsonl', 'otlp' => ['endpoint' => 'https://collector.internal/v1/logs']],
            ['exporter' => 'app.exporter', 'otlp' => ['endpoint' => 'https://collector.internal/v1/logs']],
            ['batch' => 0],
            ['batch' => 501],
            ['name' => ''],
        ] as $feed) {
            try {
                $this->load(['feed' => $feed]);
                self::fail((string) json_encode($feed));
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertNotSame('', $invalidConfigurationException->getMessage());
            }
        }

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The feed has one exporter: set exporter, json_lines or otlp.endpoint, not several.');
        $this->load(['feed' => ['exporter' => 'app.exporter', 'json_lines' => '/var/facts.jsonl']]);
    }

    public function testSiteSegmentsAreTurnedOn(): void
    {
        self::assertTrue($this->load(['serializer' => 'app.serializer', 'site_segments' => true])->getDefinition(AuditTrail::class)->getArgument(5));
    }

    /**
     * The adapters of the context stay only where what they read is registered, and an alias the application gave
     * to another service is kept.
     */
    public function testTheContextAdaptersStayOnlyWhereTheyReadSomething(): void
    {
        $bundle = new PhilAuditBundle();
        $builder = new ContainerBuilder();
        $bundle->build($builder);
        self::assertCount(1, array_filter($builder->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof ContextPass));

        $bare = $this->load([]);
        new ContextPass()->process($bare);
        self::assertFalse($bare->hasDefinition(SecurityActorResolver::class));
        self::assertFalse($bare->hasAlias(ActorResolver::class));
        self::assertFalse($bare->hasDefinition(SecurityImpersonatorResolver::class));
        self::assertFalse($bare->hasAlias(ImpersonatorResolver::class));
        self::assertFalse($bare->hasDefinition(TenancyTenantScope::class));
        self::assertFalse($bare->hasAlias(TenantScope::class));

        $full = $this->load([]);
        $full->setDefinition('security.token_storage', new Definition());
        $full->setDefinition(TenantContext::class, new Definition(TenantContext::class));
        new ContextPass()->process($full);
        self::assertTrue($full->hasDefinition(SecurityActorResolver::class));
        self::assertSame(SecurityActorResolver::class, (string) $full->getAlias(ActorResolver::class));
        self::assertSame(SecurityImpersonatorResolver::class, (string) $full->getAlias(ImpersonatorResolver::class));
        self::assertTrue($full->hasDefinition(TenancyTenantScope::class));
        self::assertSame(TenancyTenantScope::class, (string) $full->getAlias(TenantScope::class));

        $own = $this->load([]);
        $own->setAlias(ActorResolver::class, 'app.actors');
        new ContextPass()->process($own);
        self::assertFalse($own->hasDefinition(SecurityActorResolver::class));
        self::assertSame('app.actors', (string) $own->getAlias(ActorResolver::class));

        $empty = new ContainerBuilder();
        new ContextPass()->process($empty);
        self::assertFalse($empty->hasAlias(ActorResolver::class));
    }

    public function testWithoutDoctrineTheApplicationGivesTheRepository(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $without = new ContainerBuilder();
        $without->registerExtension($extension);

        $extension->prepend($without);
        self::assertSame([['connection' => null]], $without->getExtensionConfig('phil_audit'));

        $with = new ContainerBuilder();
        $with->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        });
        $extension->prepend($with);
        self::assertSame([], $with->getExtensionConfig('phil_audit'));
    }

    public function testEachSourceIsTurnedOnByItsKey(): void
    {
        $none = $this->load(['serializer' => 'app.serializer']);
        self::assertFalse($none->hasDefinition(TransactionIds::class));
        self::assertFalse($none->hasAlias(TransactionScope::class));

        foreach ([EntityChangeListener::class, SecurityAuditListener::class, ConsoleAuditListener::class, MessengerAuditListener::class] as $listener) {
            self::assertFalse($none->hasDefinition($listener));
        }

        $container = $this->load(['serializer' => 'app.serializer', 'sources' => [
            'doctrine' => ['ignore' => ['updatedAt'], 'personal_values' => 'app.personal_values'],
            'security' => true,
            'console' => ['segment' => 'commands', 'exclude' => ['app:heartbeat']],
            'messenger' => ['exclude' => ['App\\Message\\Ping']],
        ]]);
        $trail = new Reference(AuditTrail::class);
        $actors = new Reference(ActorResolver::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $doctrine = $container->getDefinition(EntityChangeListener::class);
        self::assertEquals([$trail, 'entities', ['updatedAt'], $actors, new Reference('app.personal_values')], $doctrine->getArguments());
        self::assertSame([['event' => 'onFlush'], ['event' => 'postFlush']], $doctrine->getTag('doctrine.event_listener'));
        self::assertSame([['method' => 'reset']], $doctrine->getTag('kernel.reset'));

        $security = $container->getDefinition(SecurityAuditListener::class);
        self::assertEquals([$trail, 'security'], $security->getArguments());
        self::assertSame([
            ['event' => LoginSuccessEvent::class, 'method' => 'onLoginSuccess'],
            ['event' => LoginFailureEvent::class, 'method' => 'onLoginFailure'],
            ['event' => LogoutEvent::class, 'method' => 'onLogout'],
            ['event' => 'security.switch_user', 'method' => 'onSwitchUser'],
        ], $security->getTag('kernel.event_listener'));

        $console = $container->getDefinition(ConsoleAuditListener::class);
        self::assertEquals([$trail, 'commands', ['app:heartbeat'], $actors], $console->getArguments());
        self::assertSame([['event' => 'console.terminate']], $console->getTag('kernel.event_listener'));

        $messenger = $container->getDefinition(MessengerAuditListener::class);
        self::assertEquals([$trail, 'messages', ['App\\Message\\Ping'], $actors], $messenger->getArguments());
        self::assertSame([
            ['event' => SendMessageToTransportsEvent::class, 'method' => 'onSent'],
            ['event' => WorkerMessageHandledEvent::class, 'method' => 'onHandled'],
            ['event' => WorkerMessageFailedEvent::class, 'method' => 'onFailed'],
        ], $messenger->getTag('kernel.event_listener'));

        $defaults = $this->load(['serializer' => 'app.serializer', 'sources' => ['doctrine' => true, 'console' => true, 'messenger' => true]]);
        self::assertEquals([$trail, 'entities', [], $actors, null], $defaults->getDefinition(EntityChangeListener::class)->getArguments());
        self::assertSame(['console', []], \array_slice($defaults->getDefinition(ConsoleAuditListener::class)->getArguments(), 1, 2));
        self::assertSame(['messages', []], \array_slice($defaults->getDefinition(MessengerAuditListener::class)->getArguments(), 1, 2));
        self::assertFalse($defaults->hasDefinition(SecurityAuditListener::class));
    }

    public function testEverySourceRecordsThroughTheTrail(): void
    {
        foreach (['doctrine', 'security', 'console', 'messenger'] as $source) {
            try {
                $this->load(['sources' => [$source => true]]);
                self::fail(\sprintf('The %s source needs a serializer.', $source));
            } catch (LogicException $logicException) {
                self::assertSame(\sprintf('phil_audit.sources.%s records through the AuditTrail: set phil_audit.serializer too.', $source), $logicException->getMessage());
            }
        }
    }

    public function testEachEventCarriesItsUnitOfWorkWhenAsked(): void
    {
        $container = $this->load(['serializer' => 'app.serializer', 'transaction_id' => true]);
        $ids = $container->getDefinition(TransactionIds::class);

        self::assertSame(TransactionIds::class, (string) $container->getAlias(TransactionScope::class));
        self::assertSame([
            ['event' => 'kernel.request', 'method' => 'onRequest', 'priority' => 4096],
            ['event' => 'kernel.terminate', 'method' => 'end', 'priority' => -4096],
            ['event' => 'console.command', 'method' => 'begin', 'priority' => 4096],
            ['event' => 'console.terminate', 'method' => 'end', 'priority' => -4096],
            ['event' => SendMessageToTransportsEvent::class, 'method' => 'onSend', 'priority' => 4096],
            ['event' => WorkerMessageReceivedEvent::class, 'method' => 'onReceived', 'priority' => 4096],
            ['event' => WorkerMessageHandledEvent::class, 'method' => 'end', 'priority' => -4096],
            ['event' => WorkerMessageFailedEvent::class, 'method' => 'end', 'priority' => -4096],
        ], $ids->getTag('kernel.event_listener'));
        self::assertSame([['method' => 'reset']], $ids->getTag('kernel.reset'));
    }

    public function testThePurgeIsWiredWhenEnabled(): void
    {
        $container = $this->load(['serializer' => 'app.serializer', 'anchor_reader' => 'app.reader', 'purge' => ['older_than' => 'P7Y']]);

        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalSegmentPurger::class)->getArguments());
        self::assertEquals([new Reference(AuditRowRepository::class), new Reference(DbalSegmentPurger::class), new Reference('app.reader'), new Reference(AuditTrail::class), new Reference('clock'), 'audit.purges'], $container->getDefinition(Purging::class)->getArguments());
        self::assertTrue($container->getDefinition(Purging::class)->isPublic());
        self::assertEquals([new Reference(Purging::class), new Reference('clock'), 'P7Y'], $container->getDefinition(PurgeCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(PurgeCommand::class)->hasTag('console.command'));

        $own = $this->load(['serializer' => 'app.serializer', 'anchor_file' => '/var/anchors.jsonl', 'purge' => ['segment' => 'service', 'connection' => 'audit_purge']]);
        self::assertEquals([new Reference('doctrine.dbal.audit_purge_connection')], $own->getDefinition(DbalSegmentPurger::class)->getArguments());
        self::assertEquals(new Reference(JsonLinesAnchorStore::class), $own->getDefinition(Purging::class)->getArgument(2));
        self::assertSame('service', $own->getDefinition(Purging::class)->getArgument(5));
        self::assertSame('service', $own->getDefinition(TrailVerification::class)->getArgument(2));
        self::assertNull($own->getDefinition(PurgeCommand::class)->getArgument(2));

        self::assertFalse($this->load(['serializer' => 'app.serializer', 'anchor_reader' => 'app.reader'])->hasDefinition(Purging::class));
    }

    public function testThePurgeNeedsATrailAndAnchorsAndARetentionThatReads(): void
    {
        foreach ([
            [['purge' => true, 'anchor_reader' => 'app.reader'], 'phil_audit.purge records each purge through the AuditTrail: set phil_audit.serializer too.'],
            [['purge' => true, 'serializer' => 'app.serializer'], 'phil_audit.purge removes only what an anchor holds: set phil_audit.anchor_reader or phil_audit.anchor_file too.'],
        ] as [$config, $message]) {
            try {
                $this->load($config);
                self::fail($message);
            } catch (LogicException $logicException) {
                self::assertSame($message, $logicException->getMessage());
            }
        }

        foreach ([['older_than' => 'PT0S'], ['older_than' => 'seven years'], ['older_than' => 7], ['segment' => 'Purges'], ['segment' => 'purges!'], ['segment' => "purges\n"], ['segment' => 7]] as $purge) {
            try {
                $this->load(['serializer' => 'app.serializer', 'anchor_reader' => 'app.reader', 'purge' => $purge]);
                self::fail((string) json_encode($purge));
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString('phil_audit.purge', $invalidConfigurationException->getMessage());
            }
        }
    }

    public function testTheProfilerCollectsTheRowsInDebugOnly(): void
    {
        $optional = static fn (string $id): Reference => new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $debug = new ContainerBuilder();
        $debug->setParameter('kernel.debug', true);
        $this->extension()->load([['serializer' => 'app.serializer']], $debug);

        self::assertEquals([$optional(AuditNotifier::class)], $debug->getDefinition(AuditDataCollector::class)->getArguments());
        self::assertSame([['template' => '@PhilAudit/profiler/collector.html.twig', 'id' => 'phil_audit']], $debug->getDefinition(AuditDataCollector::class)->getTag('data_collector'));
        self::assertEquals(new Reference(AuditDataCollector::class), $debug->getDefinition(AuditTrail::class)->getArgument(4));

        $profiled = new ContainerBuilder();
        $profiled->setParameter('kernel.debug', true);
        $this->extension()->load([['serializer' => 'app.serializer']], $profiled);
        $profiled->setDefinition('profiler', new Definition());
        new ContextPass()->process($profiled);
        self::assertTrue($profiled->hasDefinition(AuditDataCollector::class));
        self::assertEquals(new Reference(AuditDataCollector::class), $profiled->getDefinition(AuditTrail::class)->getArgument(4));

        new ContextPass()->process($debug);
        self::assertFalse($debug->hasDefinition(AuditDataCollector::class), 'Without a profiler, nothing collects.');
        self::assertEquals($optional(AuditNotifier::class), $debug->getDefinition(AuditTrail::class)->getArgument(4));

        $production = new ContainerBuilder();
        $production->setParameter('kernel.debug', false);
        $this->extension()->load([['serializer' => 'app.serializer']], $production);
        self::assertFalse($production->hasDefinition(AuditDataCollector::class));
        self::assertEquals($optional(AuditNotifier::class), $production->getDefinition(AuditTrail::class)->getArgument(4));

        $collectorOnly = new ContainerBuilder();
        $collectorOnly->setDefinition(AuditDataCollector::class, new Definition());
        new ContextPass()->process($collectorOnly);
        self::assertFalse($collectorOnly->hasDefinition(AuditDataCollector::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load([$config], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilAuditBundle()->getContainerExtension();
        self::assertNotNull($extension);

        return $extension;
    }
}
