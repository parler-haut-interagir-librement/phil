<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Phil\ModerationBundle\Application\Contract\TrustedHiders;
use Phil\ModerationBundle\Application\NoTrustedHiders;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\NotificationsBundle\Application\Handler\SendNotificationHandler;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\NotificationsBundle\PhilNotificationsBundle;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\Contract\PseudonymStoreInterface;
use Phil\TrustLevels\Contract\TrustStoreInterface;
use Phil\TrustLevels\Event\TrustLevelChanged;
use Phil\TrustLevels\Exception\TrustLevelsExceptionInterface;
use Phil\TrustLevels\InMemoryPseudonymStore;
use Phil\TrustLevels\InMemoryTrustStore;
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
use Phil\TrustLevelsBundle\PhilTrustLevelsBundle;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\ListedActivities;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\RecordingBus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\MergeExtensionConfigurationPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\DependencyInjection\RegisterListenersPass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(PhilTrustLevelsBundle::class)]
#[CoversClass(TrustLevelsPass::class)]
final class PhilTrustLevelsBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_trust_levels', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_trust_levels.enabled'));
        self::assertFalse($container->hasDefinition(TrustLevels::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_trust_levels.enabled'));
        self::assertSame([TrustLadder::class, 'default'], $container->getDefinition(TrustLadder::class)->getFactory());
        self::assertTrue($container->getDefinition(TrustLadder::class)->isPublic());
        self::assertSame(DbalTrustStore::class, (string) $container->getAlias(TrustStoreInterface::class));
        self::assertSame(DbalPseudonymStore::class, (string) $container->getAlias(PseudonymStoreInterface::class));
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_trust_'], $container->getDefinition(DbalTrustStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_trust_'], $container->getDefinition(DbalPseudonymStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(TrustSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_trust_'], $container->getDefinition(TrustSchemaListener::class)->getArguments());
        self::assertFalse($container->hasDefinition(Pseudonyms::class));
        self::assertSame(NoActivitySource::class, (string) $container->getAlias(ActivitySourceInterface::class));
        self::assertSame(SymfonyMemberLocks::class, (string) $container->getAlias(MemberLocksInterface::class));
        self::assertEquals([new Reference('lock.factory'), 30.0], $container->getDefinition(SymfonyMemberLocks::class)->getArguments());
        self::assertSame('lock.factory', $container->getParameter(TrustLevelsPass::LOCK_FACTORY));
        self::assertSame([['handles' => EvaluateMember::class]], $container->getDefinition(EvaluateMemberHandler::class)->getTag('messenger.message_handler'));
        self::assertSame([['handles' => EvaluateAllMembers::class]], $container->getDefinition(EvaluateAllMembersHandler::class)->getTag('messenger.message_handler'));
        self::assertSame(500, $container->getDefinition(EvaluateAllMembersHandler::class)->getArgument(2));
        self::assertEquals([new Reference(Evaluations::class)], $container->getDefinition(EvaluateMemberHandler::class)->getArguments());
        self::assertEquals(new Reference(Evaluations::class), $container->getDefinition(EvaluateAllMembersHandler::class)->getArgument(0));
        self::assertEquals([new Reference(Evaluations::class)], $container->getDefinition(EvaluateCommand::class)->getArguments());
        self::assertFalse($container->hasDefinition(TrustLevelsSchedule::class));
        self::assertSame([['command' => 'phil:trust-levels:evaluate', 'description' => 'Evaluates the trust level of the members named, or of every member']], $container->getDefinition(EvaluateCommand::class)->getTag('console.command'));
        self::assertEquals([new Reference(TrustLevels::class), 'hide_content'], $container->getDefinition(TrustLevelsTrustedHiders::class)->getArguments());
        self::assertTrue($container->getDefinition(TrustLevels::class)->isPublic());
        self::assertTrue($container->getDefinition(Evaluations::class)->isPublic());
        self::assertTrue($container->getAlias(TrustStoreInterface::class)->isPublic());
        self::assertTrue($container->getAlias(PseudonymStoreInterface::class)->isPublic());
        self::assertTrue($container->getAlias(ActivitySourceInterface::class)->isPublic());
        self::assertTrue($container->getAlias(MemberLocksInterface::class)->isPublic());
    }

    public function testTheDoctrineStoresKeepLevelsOnTheConnectionAndPrefixConfigured(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TrustTables::configure($connection->createSchemaManager()->introspectSchema(), 'club_')->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $container = $this->container(['connection' => 'trust', 'table_prefix' => 'club_', 'pseudonyms' => ['key' => str_repeat('k', 32)]]);
        $container->set('doctrine.dbal.trust_connection', $connection);
        $container->compile(true);

        $trust = $container->get(TrustLevels::class);
        self::assertInstanceOf(TrustLevels::class, $trust);
        $trust->grant('member-1', 'regular', 'moderator-1', 'Long-standing contributor');
        $pseudonyms = $container->get(Pseudonyms::class);
        self::assertInstanceOf(Pseudonyms::class, $pseudonyms);
        $handle = $pseudonyms->mask('member-1', 'forum/1')->handle;

        self::assertSame('regular', $connection->fetchOne('SELECT level FROM club_member'));
        self::assertSame($handle, $connection->fetchOne('SELECT handle FROM club_pseudonym'));
    }

    public function testTheMemoryStoresAndAPseudonymKey(): void
    {
        $container = $this->container(['store' => 'memory', 'pseudonyms' => ['key' => str_repeat('k', 32), 'privilege' => 'post_links']]);
        $container->compile(true);

        self::assertInstanceOf(InMemoryTrustStore::class, $container->get(TrustStoreInterface::class));
        self::assertInstanceOf(InMemoryPseudonymStore::class, $container->get(PseudonymStoreInterface::class));
        self::assertFalse($container->has(TrustSchemaListener::class));
        $trust = $container->get(TrustLevels::class);
        self::assertInstanceOf(TrustLevels::class, $trust);
        $trust->grant('member-1', 'basic', 'moderator-1', 'Known in person');
        $pseudonyms = $container->get(Pseudonyms::class);
        self::assertInstanceOf(Pseudonyms::class, $pseudonyms);
        self::assertStringStartsWith('p-', $pseudonyms->mask('member-1', 'course:intro')->handle);
    }

    public function testACustomLadderIsReadFromTheConfiguration(): void
    {
        $container = $this->container(['store' => 'memory', 'ladder' => [
            'levels' => [['name' => 'visitor'], ['name' => 'student', 'requires' => ['at_least' => ['lessons' => 2]]]],
            'privileges' => ['ask_questions' => 'student'],
        ]]);
        $container->compile(true);

        $ladder = $container->get(TrustLadder::class);
        self::assertInstanceOf(TrustLadder::class, $ladder);
        self::assertSame('visitor', $ladder->entry()->name);
        self::assertSame(['ask_questions' => 'student'], $ladder->privileges);
    }

    public function testAWrongLadderStopsTheBuildWithTheLibrarysReason(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The privilege "ask_questions" opens at the level "teacher", which the ladder does not have.');

        $this->load([['ladder' => ['levels' => [['name' => 'visitor']], 'privileges' => ['ask_questions' => 'teacher']]]]);
    }

    public function testTheDoctrineStoreCanBeNamed(): void
    {
        $container = $this->load([['store' => 'doctrine']]);

        self::assertSame(DbalTrustStore::class, (string) $container->getAlias(TrustStoreInterface::class));
    }

    public function testTheReasonOfAWrongLadderIsKeptAsItsCause(): void
    {
        try {
            $this->load([['ladder' => ['levels' => [['name' => 'visitor']], 'privileges' => ['ask_questions' => 'teacher']]]]);
            self::fail('The ladder was accepted.');
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            self::assertSame(0, $invalidConfigurationException->getCode());
            self::assertInstanceOf(TrustLevelsExceptionInterface::class, $invalidConfigurationException->getPrevious());
        }
    }

    public function testALadderThatIsNotAMapIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The ladder is a map in the format of TrustLadder::fromArray(), or null for the default ladder.');

        $this->load([['ladder' => 'community']]);
    }

    public function testTheEvaluationsReadTheConfiguredSourceAndRunWithoutLocksWhenTheFactoryIsMissing(): void
    {
        $source = new ListedActivities(['member-1' => new Activity(new DateTimeImmutable('2026-01-01 00:00:00 UTC'), ['approved_contributions' => 1])]);
        $container = $this->container(['store' => 'memory', 'evaluation' => ['activity_source' => 'app.activities', 'batch' => 50]]);
        $container->register('app.activities', ListedActivities::class)->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('app.activities', $source);

        $evaluations = $container->get(Evaluations::class);
        self::assertInstanceOf(Evaluations::class, $evaluations);
        self::assertSame('basic', $evaluations->evaluate('member-1')?->to);
        self::assertInstanceOf(NoMemberLocks::class, $container->get(MemberLocksInterface::class));
        self::assertFalse($container->has(SymfonyMemberLocks::class));
    }

    public function testTheLocksOfTheConfiguredFactory(): void
    {
        $container = $this->container(['store' => 'memory', 'lock' => ['factory' => 'app.locks', 'ttl' => 5.0]]);
        $container->set('app.locks', new LockFactory(new InMemoryStore()));
        $container->compile(true);

        self::assertInstanceOf(SymfonyMemberLocks::class, $container->get(MemberLocksInterface::class));
    }

    public function testNoLockFactoryMeansNoLocks(): void
    {
        $container = $this->load([['lock' => ['factory' => null]]]);

        self::assertSame(NoMemberLocks::class, (string) $container->getAlias(MemberLocksInterface::class));
        self::assertTrue($container->getAlias(MemberLocksInterface::class)->isPublic());
        self::assertFalse($container->hasParameter(TrustLevelsPass::LOCK_FACTORY));
        self::assertFalse($container->hasDefinition(SymfonyMemberLocks::class));
        self::assertTrue($container->hasDefinition(NoMemberLocks::class));
    }

    public function testAMissingLockFactoryFallsBackToAPublicAlias(): void
    {
        $container = $this->merged(['store' => 'memory']);
        new TrustLevelsPass()->process($container);

        self::assertSame(NoMemberLocks::class, (string) $container->getAlias(MemberLocksInterface::class));
        self::assertTrue($container->getAlias(MemberLocksInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(NoMemberLocks::class));
    }

    public function testTheLockPassLeavesAContainerWithoutTheBundleAlone(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(TrustLevelsPass::LOCK_FACTORY, 'lock.factory');
        new TrustLevelsPass()->process($container);

        self::assertFalse($container->hasAlias(MemberLocksInterface::class));
    }

    public function testTheLockPassNeedsItsParameter(): void
    {
        $container = new ContainerBuilder();
        $container->register(SymfonyMemberLocks::class, SymfonyMemberLocks::class);
        new TrustLevelsPass()->process($container);

        self::assertTrue($container->hasDefinition(SymfonyMemberLocks::class));
        self::assertFalse($container->hasAlias(MemberLocksInterface::class));
    }

    public function testTheLockFactoryParameterMustNameAService(): void
    {
        $container = new ContainerBuilder();
        $container->register(SymfonyMemberLocks::class, SymfonyMemberLocks::class);
        $container->register('5', LockFactory::class);
        $container->setParameter(TrustLevelsPass::LOCK_FACTORY, 5);
        new TrustLevelsPass()->process($container);

        self::assertFalse($container->hasDefinition(SymfonyMemberLocks::class));
    }

    public function testTheSchedule(): void
    {
        $container = $this->load([['evaluation' => ['activity_source' => 'app.activities', 'schedule' => ['enabled' => true, 'every' => '6 hours', 'time' => '23:59']]]]);

        self::assertSame(['6 hours', '23:59'], $container->getDefinition(TrustLevelsSchedule::class)->getArguments());
        self::assertSame([['name' => 'phil_trust_levels']], $container->getDefinition(TrustLevelsSchedule::class)->getTag('scheduler.schedule_provider'));
    }

    public function testTheScheduleDefaults(): void
    {
        $container = $this->load([['evaluation' => ['schedule' => true]]]);

        self::assertSame(['1 day', '03:00'], $container->getDefinition(TrustLevelsSchedule::class)->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        yield 'prefix with a dash' => [['table_prefix' => 'trust-'], 'A table prefix is a lowercase letter'];
        yield 'prefix not a string' => [['table_prefix' => 12], 'A table prefix is a lowercase letter'];
        yield 'batch of zero' => [['evaluation' => ['batch' => 0]], 'phil_trust_levels.evaluation.batch'];
        yield 'batch above the bound' => [['evaluation' => ['batch' => 1001]], 'phil_trust_levels.evaluation.batch'];
        yield 'period of nonsense' => [['evaluation' => ['schedule' => ['every' => 'whenever']]], 'The period is a positive relative time'];
        yield 'period of zero' => [['evaluation' => ['schedule' => ['every' => '0 days']]], 'The period is a positive relative time'];
        yield 'period backwards' => [['evaluation' => ['schedule' => ['every' => '-1 day']]], 'The period is a positive relative time'];
        yield 'period empty' => [['evaluation' => ['schedule' => ['every' => '']]], 'The period is a positive relative time'];
        yield 'period of spaces' => [['evaluation' => ['schedule' => ['every' => '  ']]], 'The period is a positive relative time'];
        yield 'period not a string' => [['evaluation' => ['schedule' => ['every' => 3]]], 'The period is a positive relative time'];
        yield 'time past midnight' => [['evaluation' => ['schedule' => ['time' => '24:00']]], 'The time is HH:MM, in UTC'];
        yield 'time without minutes' => [['evaluation' => ['schedule' => ['time' => '3']]], 'The time is HH:MM, in UTC'];
        yield 'time with a line feed' => [['evaluation' => ['schedule' => ['time' => "03:00\n"]]], 'The time is HH:MM, in UTC'];
        yield 'time not a string' => [['evaluation' => ['schedule' => ['time' => 300]]], 'The time is HH:MM, in UTC'];
        yield 'pseudonym privilege in uppercase' => [['pseudonyms' => ['privilege' => 'Pseudonym']], 'A privilege is a lowercase letter'];
        yield 'moderation privilege empty' => [['moderation' => ['privilege' => '']], 'A privilege is a lowercase letter'];
        yield 'moderation privilege not a string' => [['moderation' => ['privilege' => 7]], 'A privilege is a lowercase letter'];
        yield 'lock lifetime under a second' => [['lock' => ['ttl' => 0.5]], 'phil_trust_levels.lock.ttl'];
        yield 'empty connection' => [['connection' => ''], 'phil_trust_levels.connection'];
        yield 'unknown store' => [['store' => 'redis'], 'phil_trust_levels.store'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationOutsideTheRulesIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheBoundsAreAccepted(): void
    {
        $container = $this->load([['table_prefix' => 'a', 'evaluation' => ['batch' => 1000, 'schedule' => ['enabled' => true, 'every' => '1 minute', 'time' => '00:00']], 'lock' => ['ttl' => 1.0]]]);

        self::assertSame(1000, $container->getDefinition(EvaluateAllMembersHandler::class)->getArgument(2));
        self::assertSame('00:00', $container->getDefinition(TrustLevelsSchedule::class)->getArgument(1));
        self::assertSame(1.0, $container->getDefinition(SymfonyMemberLocks::class)->getArgument(1));
        self::assertSame('a', $container->getDefinition(DbalTrustStore::class)->getArgument(1));
        self::assertSame(1, $this->load([['evaluation' => ['batch' => 1]]])->getDefinition(EvaluateAllMembersHandler::class)->getArgument(2));
        self::assertSame('19:59', $this->load([['evaluation' => ['schedule' => ['time' => '19:59']]]])->getDefinition(TrustLevelsSchedule::class)->getArgument(1));
    }

    public function testTheModerationTrustsTheMembersWhoseLevelOpensHiding(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->register(NoTrustedHiders::class, NoTrustedHiders::class);
        $container->setAlias(TrustedHiders::class, NoTrustedHiders::class)->setPublic(true);
        $container->compile(true);

        $hiders = $container->get(TrustedHiders::class);
        self::assertInstanceOf(TrustLevelsTrustedHiders::class, $hiders);
        $trust = $container->get(TrustLevels::class);
        self::assertInstanceOf(TrustLevels::class, $trust);
        $trust->grant('member-1', 'regular', 'moderator-1', 'Long-standing contributor');
        self::assertTrue($hiders->canHide(MemberId::of('member-1')));
    }

    public function testThePrivateAliasOfTheModerationStaysPrivate(): void
    {
        $container = $this->merged(['store' => 'memory']);
        $container->setAlias(TrustedHiders::class, NoTrustedHiders::class);
        new TrustLevelsPass()->process($container);

        self::assertSame(TrustLevelsTrustedHiders::class, (string) $container->getAlias(TrustedHiders::class));
        self::assertFalse($container->getAlias(TrustedHiders::class)->isPublic());
    }

    public function testTheApplicationsOwnTrustedHidersStay(): void
    {
        $container = $this->merged(['store' => 'memory']);
        $container->setAlias(TrustedHiders::class, 'app.hiders');
        new TrustLevelsPass()->process($container);

        self::assertSame('app.hiders', (string) $container->getAlias(TrustedHiders::class));
    }

    public function testWithoutTheModerationPortNothingIsAliased(): void
    {
        $container = $this->merged(['store' => 'memory']);
        new TrustLevelsPass()->process($container);

        self::assertFalse($container->hasAlias(TrustedHiders::class));
    }

    public function testADisabledModerationAdapterLeavesTheModerationTrustingNobody(): void
    {
        $container = $this->merged(['store' => 'memory', 'moderation' => ['enabled' => false]]);
        $container->setAlias(TrustedHiders::class, NoTrustedHiders::class);
        new TrustLevelsPass()->process($container);

        self::assertFalse($container->hasDefinition(TrustLevelsTrustedHiders::class));
        self::assertSame(NoTrustedHiders::class, (string) $container->getAlias(TrustedHiders::class));
    }

    public function testTheModerationPrivilegeIsConfigured(): void
    {
        $container = $this->load([['moderation' => ['privilege' => 'create_group']]]);

        self::assertSame('create_group', $container->getDefinition(TrustLevelsTrustedHiders::class)->getArgument(1));
    }

    public function testThePrivacyRequestsReachTheDoctrineStoresUnderTheLocks(): void
    {
        $container = $this->load([['table_prefix' => 'app_trust_']]);
        $definition = $container->getDefinition(TrustLevelsPrivacy::class);

        self::assertEquals([new Reference(DbalTrustStore::class), new Reference(DbalPseudonymStore::class), new Reference(MemberLocksInterface::class), 'app_trust_'], $definition->getArguments());
        self::assertTrue($definition->hasTag('phil_privacy.exporter'));
        self::assertTrue($definition->hasTag('phil_privacy.eraser'));
    }

    public function testThePrivacyRequestsWorkInACompiledContainer(): void
    {
        $container = $this->container(['lock' => ['factory' => null]]);
        $container->register('doctrine.dbal.default_connection', Connection::class)->setFactory([DriverManager::class, 'getConnection'])->setArguments([['driver' => 'pdo_sqlite', 'memory' => true]]);
        $container->setAlias('test.privacy', TrustLevelsPrivacy::class)->setPublic(true);
        $container->compile(true);

        $privacy = $container->get('test.privacy');
        self::assertInstanceOf(TrustLevelsPrivacy::class, $privacy);
        self::assertSame('trust_levels', $privacy->module()->value);
    }

    public function testThePrivacyRequestsCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => ['enabled' => false]]])->hasDefinition(TrustLevelsPrivacy::class));
    }

    public function testTheMemoryStoresAnswerNoPrivacyRequest(): void
    {
        self::assertFalse($this->load([['store' => 'memory']])->hasDefinition(TrustLevelsPrivacy::class));
    }

    public function testTheNoticesNeedTheNotificationsBundle(): void
    {
        self::assertFalse($this->load([])->hasDefinition(TrustChangeNotifier::class));

        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', ['AppBundle' => 'App\\AppBundle']);
        $this->extension()->load([], $container);
        self::assertFalse($container->hasDefinition(TrustChangeNotifier::class));
    }

    public function testTheNoticesListenToTheChangesOfLevel(): void
    {
        $container = $this->withNotifications([]);
        $definition = $container->getDefinition(TrustChangeNotifier::class);

        self::assertEquals([new Reference(Notifications::class)], $definition->getArguments());
        self::assertSame([['event' => TrustLevelChanged::class]], $definition->getTag('kernel.event_listener'));
    }

    public function testTheNoticesCanBeTurnedOff(): void
    {
        self::assertFalse($this->withNotifications([['notifications' => ['enabled' => false]]])->hasDefinition(TrustChangeNotifier::class));
    }

    public function testAGrantTellsTheMemberThroughTheNotifications(): void
    {
        $bus = new RecordingBus();
        $types = [];

        foreach (TrustChangeNotifier::types() as $key => $type) {
            $types[] = new NotificationType($key, $type['channels'], importance: $type['importance']);
        }

        $container = $this->container(['store' => 'memory']);
        $container->setParameter('kernel.bundles', ['PhilNotificationsBundle' => PhilNotificationsBundle::class]);
        $container->register('event_dispatcher', EventDispatcher::class)->setPublic(true);
        $container->register(Notifications::class, Notifications::class)->setSynthetic(true);
        $container->addCompilerPass(new RegisterListenersPass());
        $container->compile(true);
        $container->set(Notifications::class, new Notifications(new NotificationTypes(...$types), new ReflectionClass(SendNotificationHandler::class)->newInstanceWithoutConstructor(), $bus));

        $trust = $container->get(TrustLevels::class);
        self::assertInstanceOf(TrustLevels::class, $trust);
        $trust->grant('member-1', 'member', 'moderator-1', 'Runs the study group');

        self::assertCount(1, $bus->messages);
        $message = $bus->messages[0];
        self::assertInstanceOf(SendNotification::class, $message);
        self::assertSame('trust_levels.raised', $message->type);
        self::assertSame(['member-1'], $message->recipients);
    }

    public function testTheNotificationTypesArePrependedWhenTheNotificationsBundleIsThere(): void
    {
        $container = new ContainerBuilder();
        $notifications = new PhilNotificationsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $notifications);
        $container->registerExtension($notifications);
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([['types' => TrustChangeNotifier::types()]], $container->getExtensionConfig('phil_notifications'));
    }

    public function testNothingIsPrependedWithoutTheNotificationsBundle(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('phil_notifications'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function withNotifications(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', ['PhilNotificationsBundle' => PhilNotificationsBundle::class]);
        $this->extension()->load($configs, $container);

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function container(array $config): ContainerBuilder
    {
        $bundle = new PhilTrustLevelsBundle();
        $container = new ContainerBuilder();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $container->registerExtension($extension);
        $container->loadFromExtension('phil_trust_levels', $config);

        $bundle->build($container);

        return $container;
    }

    /**
     * The container once the configuration is loaded, before the compiler passes.
     *
     * @param array<string, mixed> $config
     */
    private function merged(array $config): ContainerBuilder
    {
        $container = $this->container($config);
        new MergeExtensionConfigurationPass()->process($container);

        return $container;
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilTrustLevelsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
