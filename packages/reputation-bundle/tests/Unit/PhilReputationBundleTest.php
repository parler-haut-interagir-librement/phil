<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit;

use LogicException;
use Phil\Reputation\Contract\ReputationStoreInterface;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\Reputation;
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
use Phil\ReputationBundle\PhilReputationBundle;
use Phil\ReputationBundle\Tests\Unit\Fixture\Log;
use Phil\TrustLevelsBundle\Application\Evaluations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(PhilReputationBundle::class)]
final class PhilReputationBundleTest extends TestCase
{
    private const array SERVICES = [Recognitions::class, Standings::class, Histories::class, Reputation::class, ReputationRules::class, ReputationStoreInterface::class];

    /**
     * No lock, no cache, no Messenger, no dispatcher: what a script has.
     */
    public function testTheServicesInMemoryWithNothingElse(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->compile(true);
        $this->service($container, Recognitions::class)->recognize('helpful', 'bob', 'ada', 'answer:1');

        self::assertSame(11, $this->service($container, Standings::class)->of('ada')->points);
        self::assertTrue($this->service($container, Histories::class)->of('ada', 'ada')[0]->hidden);
        self::assertInstanceOf(InMemoryReputationStore::class, $container->get(ReputationStoreInterface::class));
        self::assertEquals(ReputationRules::default(), $container->get(ReputationRules::class));

        foreach (self::SERVICES as $service) {
            self::assertTrue($container->has($service), $service);
        }
    }

    public function testTheLockTheCacheAndTheDispatcherOfTheApplication(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->register('event_dispatcher', EventDispatcher::class)->setPublic(true);
        $container->register('cache.app', ArrayAdapter::class)->setPublic(true);
        $container->register('lock.factory', LockFactory::class)->setArguments([new Definition(InMemoryStore::class)]);
        $container->register('logger', Log::class)->setPublic(true);
        $container->getAlias(MemberLocksInterface::class)->setPublic(true);
        $container->compile(true);
        $heard = [];
        $this->service($container, EventDispatcher::class, 'event_dispatcher')->addListener(ReputationChanged::class, static function (ReputationChanged $event) use (&$heard): never {
            $heard[] = $event->change->member;

            throw new LogicException('A listener.');
        });
        $this->service($container, Recognitions::class)->recognize('helpful', 'bob', 'ada', 'answer:1');
        // The library's own service tells its events too.
        $this->service($container, Reputation::class)->recognize('helpful', 'cleo', 'ada', 'answer:1');
        $this->service($container, Standings::class)->of('ada');

        self::assertSame(['ada', 'ada'], $heard);
        self::assertCount(2, $this->service($container, Log::class, 'logger')->lines);
        self::assertCount(1, $this->service($container, ArrayAdapter::class, 'cache.app')->getValues());
        self::assertInstanceOf(SymfonyMemberLocks::class, $container->get(MemberLocksInterface::class));
    }

    public function testTheLedgerInDoctrine(): void
    {
        $container = $this->container(['connection' => 'community', 'table_prefix' => 'app_']);
        $connection = new Reference('doctrine.dbal.community_connection');

        self::assertSame([DbalReputationStore::class, DbalReputationStore::class, DbalLedgerTransaction::class], array_map(static fn (string $alias): string => (string) $container->getAlias($alias), [ReputationStoreInterface::class, SerialVotesInterface::class, LedgerTransactionInterface::class]));
        self::assertEquals([$connection, 'app_'], $container->getDefinition(DbalReputationStore::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(DbalLedgerTransaction::class)->getArguments());
        self::assertEquals([$connection, 'app_'], $container->getDefinition(ReputationSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'community']], $container->getDefinition(ReputationSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference(DbalReputationStore::class), new Reference(Recognitions::class), 'app_'], $container->getDefinition(ReputationPrivacy::class)->getArguments());
        self::assertTrue($container->getDefinition(ReputationPrivacy::class)->hasTag('phil_privacy.exporter'));
        self::assertTrue($container->getDefinition(ReputationPrivacy::class)->hasTag('phil_privacy.eraser'));
        self::assertSame([['event' => ReputationChanged::class, 'priority' => 100]], $container->getDefinition(ForgetCachedStanding::class)->getTag('kernel.event_listener'));
        self::assertTrue($container->getAlias(ReputationStoreInterface::class)->isPublic());

        self::assertEquals([new Reference(Standings::class)], $container->getDefinition(ForgetCachedStanding::class)->getArguments());

        $byDefault = $this->container(['store' => 'doctrine']);
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_reputation_'], $byDefault->getDefinition(DbalReputationStore::class)->getArguments());
    }

    public function testTheMemoryStoreHasNeitherTransactionNorListNorPersonalData(): void
    {
        $container = $this->container(['store' => 'memory']);

        self::assertSame([NoTransaction::class, NoSerialVotes::class], array_map(static fn (string $alias): string => (string) $container->getAlias($alias), [LedgerTransactionInterface::class, SerialVotesInterface::class]));
        self::assertTrue($container->hasDefinition(NoSerialVotes::class));
        self::assertTrue($container->getAlias(ReputationStoreInterface::class)->isPublic());

        foreach ([ReputationPrivacy::class, DbalReputationStore::class, ReputationSchemaListener::class] as $absent) {
            self::assertFalse($container->hasDefinition($absent));
        }

        self::assertFalse($this->container(['privacy' => ['enabled' => false]])->hasDefinition(ReputationPrivacy::class));
    }

    public function testTheLockAndTheCacheOfTheConfiguration(): void
    {
        $container = $this->container([]);
        self::assertEquals([new Reference('lock.factory', ContainerInterface::NULL_ON_INVALID_REFERENCE), 30.0], $container->getDefinition(SymfonyMemberLocks::class)->getArguments());
        self::assertEquals(new Reference('cache.app', ContainerInterface::NULL_ON_INVALID_REFERENCE), $container->getDefinition(Standings::class)->getArgument(2));
        self::assertSame(300, $container->getDefinition(Standings::class)->getArgument(3));

        $none = $this->container(['lock' => ['factory' => null], 'cache' => ['pool' => null, 'ttl' => 1]]);
        self::assertSame(NoMemberLocks::class, (string) $none->getAlias(MemberLocksInterface::class));
        self::assertTrue($none->hasDefinition(NoMemberLocks::class));
        self::assertNull($none->getDefinition(Standings::class)->getArgument(2));
        self::assertSame(1, $none->getDefinition(Standings::class)->getArgument(3));
    }

    /**
     * A service missing by default is done without; one the application names is not.
     *
     * @param array<string, mixed> $config
     */
    #[DataProvider('absentServices')]
    public function testAServiceNamedAndAbsentStopsTheBuild(array $config): void
    {
        $this->expectException(ServiceNotFoundException::class);
        $this->container(['store' => 'memory'] + $config)->compile(true);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function absentServices(): iterable
    {
        yield 'lock' => [['lock' => ['factory' => 'app.lock']]];
        yield 'cache' => [['cache' => ['pool' => 'app.cache']]];
        yield 'subjects' => [['subjects' => 'app.subjects']];
    }

    public function testThePages(): void
    {
        $container = $this->container(['pages' => ['enabled' => true]], ['PhilUxKitBundle']);

        foreach ([HistoryController::class, MemberController::class, SerialVotesController::class] as $controller) {
            self::assertTrue($container->getDefinition($controller)->isPublic());
            self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'));
            self::assertContains('@PhilReputation/layout.html.twig', $container->getDefinition($controller)->getArguments());
        }

        self::assertSame(50, $container->getDefinition(HistoryController::class)->getArgument(6));
        self::assertSame(50, $container->getDefinition(MemberController::class)->getArgument(9));
        self::assertTrue($container->getDefinition(ReputationVoter::class)->hasTag('security.voter'));
        self::assertSame('ROLE_MODERATOR', $container->getDefinition(ReputationVoter::class)->getArgument(2));
        self::assertSame(CurrentMember::class, (string) $container->getAlias(CurrentMemberInterface::class));

        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(CurrentMember::class)->getArguments());
        self::assertEquals(new Reference(SerialVotesInterface::class), $container->getDefinition(SerialVotesController::class)->getArgument(0));

        self::assertFalse($this->container([])->hasDefinition(HistoryController::class));
    }

    public function testThePagesOfAnApplicationWithItsOwnLayoutAndMembers(): void
    {
        $container = $this->container(['subjects' => 'app.subjects', 'pages' => ['enabled' => true, 'layout' => 'base.html.twig', 'current_member' => 'app.member']], ['PhilUxKitBundle']);

        self::assertSame('base.html.twig', $container->getDefinition(HistoryController::class)->getArgument(5));
        self::assertSame('app.member', (string) $container->getAlias(CurrentMemberInterface::class));
        self::assertFalse($container->hasDefinition(CurrentMember::class));
        self::assertSame('app.subjects', (string) $container->getAlias(SubjectDirectoryInterface::class));
        self::assertFalse($container->hasDefinition(NoSubjects::class));

        // Without the kit, the page would fail when it is read: the build says it.
        $this->expectExceptionObject(new LogicException('The pages draw with the recipes of phil/ux-kit-bundle: register Phil\UxKitBundle\PhilUxKitBundle.'));
        $this->container(['pages' => ['enabled' => true]]);
    }

    public function testTheLinksFollowTheBundlesInstalled(): void
    {
        $links = [ReputationActivitySource::class, EvaluateTrustLevel::class, SerializedRecognitions::class, ReportSerialVoting::class];
        $alone = $this->container([]);
        $linked = $this->container(['moderation' => ['target_type' => 'member', 'reason' => 'spam']], ['PhilTrustLevelsBundle', 'PhilQaBundle']);

        foreach ($links as $link) {
            self::assertFalse($alone->hasDefinition($link), $link);
            self::assertTrue($linked->hasDefinition($link), $link);
        }

        self::assertEquals(new Reference(Evaluations::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), $linked->getDefinition(EvaluateTrustLevel::class)->getArgument(0));
        self::assertEquals([new Reference('.inner'), new Reference(MemberLocksInterface::class), new Reference(LedgerTransactionInterface::class), new Reference(Standings::class), new Reference(HeldEvents::class)], $linked->getDefinition(SerializedRecognitions::class)->getArguments());
        self::assertSame('reputation', $linked->getDefinition(ReputationActivitySource::class)->getArgument(2));
        self::assertSame([['event' => ReputationChanged::class]], $linked->getDefinition(EvaluateTrustLevel::class)->getTag('kernel.event_listener'));
        self::assertSame([['event' => SerialVotingDetected::class]], $linked->getDefinition(ReportSerialVoting::class)->getTag('kernel.event_listener'));
        self::assertSame(['member', 'spam', '%kernel.default_locale%'], \array_slice($linked->getDefinition(ReportSerialVoting::class)->getArguments(), 2, 3));
        self::assertFalse($this->container(['trust_levels' => ['enabled' => false]], ['PhilTrustLevelsBundle'])->hasDefinition(EvaluateTrustLevel::class));
    }

    /**
     * The bundles are registered, and switched off in their own configuration: nothing to decorate, nothing to call.
     */
    public function testTheLinkedBundlesSwitchedOff(): void
    {
        $container = $this->container(['store' => 'memory'], ['PhilTrustLevelsBundle', 'PhilQaBundle']);
        $container->getDefinition(EvaluateTrustLevel::class)->setPublic(true);
        $container->compile(true);

        self::assertFalse($container->has(ReputationActivitySource::class));
        self::assertFalse($container->has(SerializedRecognitions::class));
        self::assertInstanceOf(EvaluateTrustLevel::class, $container->get(EvaluateTrustLevel::class));
    }

    public function testTheBundleSwitchedOff(): void
    {
        self::assertFalse($this->container(['enabled' => false])->hasDefinition(Recognitions::class));
    }

    public function testTheRulesOfTheConfiguration(): void
    {
        $container = $this->container(['store' => 'memory', 'rules' => ['daily_cap' => 5, 'kinds' => ['kind' => ['points' => 3]]]]);
        $container->compile(true);

        self::assertSame(5, $this->service($container, ReputationRules::class)->dailyCap);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrong')]
    public function testAWrongConfigurationStopsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);
        $this->container($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrong(): iterable
    {
        yield 'rules that are no map' => [['rules' => 'none'], 'The rules are a map'];
        yield 'a wrong rule' => [['rules' => ['daily_cap' => 0, 'kinds' => ['helpful' => ['points' => 3]]]], 'daily cap'];
        yield 'store' => [['store' => 'redis'], 'store'];
        yield 'an empty connection' => [['connection' => ''], 'connection'];
        yield 'a prefix' => [['table_prefix' => 'Phil-'], 'A table prefix is a lowercase letter'];
        yield 'a prefix that is no text' => [['table_prefix' => 5], 'A table prefix is a lowercase letter'];
        yield 'a lock too short' => [['lock' => ['ttl' => 0.9]], 'lock.ttl'];
        yield 'a cache too short' => [['cache' => ['ttl' => 0]], 'cache.ttl'];
        yield 'a cache too long' => [['cache' => ['ttl' => 86_401]], 'cache.ttl'];
        yield 'an empty layout' => [['pages' => ['layout' => '']], 'pages.layout'];
        yield 'an empty role' => [['pages' => ['moderator_role' => '']], 'moderator_role'];
        yield 'no line' => [['pages' => ['history' => 0]], 'pages.history'];
        yield 'too many lines' => [['pages' => ['history' => 501]], 'pages.history'];
        yield 'a metric' => [['trust_levels' => ['metric' => 'Reputation']], 'A metric is a lowercase letter'];
        yield 'a metric that is no text' => [['trust_levels' => ['metric' => 5]], 'A metric is a lowercase letter'];
        yield 'a metric too long' => [['trust_levels' => ['metric' => str_repeat('a', 65)]], 'A metric is a lowercase letter'];
        yield 'a metric with a line break' => [['trust_levels' => ['metric' => "a\n"]], 'A metric is a lowercase letter'];
        yield 'a target type' => [['moderation' => ['target_type' => 'A member']], 'A target type is a lowercase letter'];
        yield 'a target type that is no text' => [['moderation' => ['target_type' => 5]], 'A target type is a lowercase letter'];
        yield 'a target type with a line break' => [['moderation' => ['target_type' => "a\n"]], 'A target type is a lowercase letter'];
        yield 'an empty reason' => [['moderation' => ['reason' => '']], 'moderation.reason'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('bounds')]
    public function testTheBoundsAreAccepted(array $config): void
    {
        self::assertTrue($this->container($config)->hasDefinition(Recognitions::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function bounds(): iterable
    {
        yield 'lowest' => [['lock' => ['ttl' => 1.0], 'cache' => ['ttl' => 1], 'pages' => ['enabled' => false, 'history' => 1], 'trust_levels' => ['metric' => 'a'], 'moderation' => ['target_type' => 'a']]];
        yield 'highest' => [['cache' => ['ttl' => 86_400], 'pages' => ['enabled' => false, 'history' => 500], 'trust_levels' => ['metric' => 'a'.str_repeat('9', 63)], 'moderation' => ['target_type' => 'a'.str_repeat('.', 63)]]];
        yield 'no target type' => [['moderation' => ['target_type' => null]]];
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string>         $bundles
     */
    private function container(array $config, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir(), 'kernel.default_locale' => 'en', 'kernel.bundles' => array_fill_keys($bundles, 'the class')]));
        $extension = new PhilReputationBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        self::assertSame('phil_reputation', $extension->getAlias());
        $extension->load([$config], $container);

        return $container;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(ContainerBuilder $container, string $class, ?string $id = null): object
    {
        $service = $container->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
