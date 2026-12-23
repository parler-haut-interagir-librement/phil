<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\Contract\SeversOnBlockInterface;
use Phil\UserBlocksBundle\Application\InstanceAwareUserBlocksStore;
use Phil\UserBlocksBundle\Application\InstanceBlock;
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
use Phil\UserBlocksBundle\PhilUserBlocksBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\DependencyInjection\RegisterListenersPass;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(PhilUserBlocksBundle::class)]
final class PhilUserBlocksBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_user_blocks', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_user_blocks.enabled'));
        self::assertFalse($container->hasDefinition(UserBlocks::class));
        self::assertFalse($container->hasAlias(UserBlocksStoreInterface::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');

        self::assertTrue($container->getParameter('phil_user_blocks.enabled'));
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_user_blocks.clock')->getFactory());
        self::assertSame(DbalUserBlocksStore::class, (string) $container->getAlias(UserBlocksStoreInterface::class));
        self::assertTrue($container->getAlias(UserBlocksStoreInterface::class)->isPublic());
        self::assertEquals([$connection, 'phil_user_blocks_'], $container->getDefinition(DbalUserBlocksStore::class)->getArguments());
        self::assertEquals([$connection, 'phil_user_blocks_'], $container->getDefinition(UserBlocksSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(UserBlocksSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([
            new Reference(InstanceAwareUserBlocksStore::class),
            new Reference('phil_user_blocks.clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(UserBlocks::class)->getArguments());
        self::assertTrue($container->getDefinition(UserBlocks::class)->isPublic());
        self::assertEquals([new Reference(UserBlocks::class)], $container->getDefinition(PurgeExpiredRestrictionsHandler::class)->getArguments());
        self::assertSame([['handles' => PurgeExpiredRestrictions::class]], $container->getDefinition(PurgeExpiredRestrictionsHandler::class)->getTag('messenger.message_handler'));
        self::assertEquals([new Reference(UserBlocks::class)], $container->getDefinition(PurgeCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:user-blocks:purge', 'description' => 'Removes the measures and keyword filters that ended']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(UserBlocksSchedule::class));
        self::assertEquals([new Reference(UserBlocksStoreInterface::class), 'phil_user_blocks_', new Reference(InstanceBlocksStoreInterface::class)], $container->getDefinition(UserBlocksPrivacy::class)->getArguments());
        self::assertSame(DbalInstanceBlocksStore::class, (string) $container->getAlias(InstanceBlocksStoreInterface::class));
        self::assertEquals([$connection, 'phil_user_blocks_'], $container->getDefinition(DbalInstanceBlocksStore::class)->getArguments());
        self::assertEquals([new Reference(InstanceBlocksStoreInterface::class), new Reference('phil_user_blocks.clock')], $container->getDefinition(InstanceBlocks::class)->getArguments());
        self::assertTrue($container->getDefinition(InstanceBlocks::class)->isPublic());
        self::assertEquals([new Reference(UserBlocksStoreInterface::class), new Reference(InstanceBlocksStoreInterface::class)], $container->getDefinition(InstanceAwareUserBlocksStore::class)->getArguments());
        self::assertEquals([new Reference(InstanceBlocks::class)], $container->getDefinition(InstanceBlocksCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:user-blocks:instance', 'description' => 'Lists, takes or removes the measures of the instance, which each member may lift for themselves']], $container->getDefinition(InstanceBlocksCommand::class)->getTag('console.command'));
        self::assertSame([['event' => RestrictionAdded::class]], $container->getDefinition(SeverOnBlock::class)->getTag('kernel.event_listener'));
        self::assertEquals([new TaggedIteratorArgument(SeverOnBlock::TAG)], $container->getDefinition(SeverOnBlock::class)->getArguments());
        self::assertSame([SeverOnBlock::TAG => [[]]], $container->getAutoconfiguredInstanceof()[SeversOnBlockInterface::class]->getTags());
        self::assertEquals([new Reference(UserBlocks::class)], $container->getDefinition(UserBlocksExtension::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(UserBlocksExtension::class)->getTag('twig.attribute_extension'));
        // Without it, TwigBundle does not find the extension when a template calls one of its functions.
        self::assertSame([[]], $container->getDefinition(UserBlocksExtension::class)->getTag('twig.runtime'));
        self::assertSame([['method' => 'reset']], $container->getDefinition(UserBlocksExtension::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(CurrentMember::class));
        self::assertFalse($container->hasDefinition(SettingsController::class));
    }

    public function testTheSettingsPage(): void
    {
        $container = $this->load([['settings' => true]]);

        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(CurrentMember::class)->getArguments());
        self::assertEquals([
            new Reference(UserBlocks::class),
            new Reference(UserBlocksStoreInterface::class),
            new Reference('phil_user_blocks.clock'),
            new Reference(CurrentMemberInterface::class),
            new Reference('security.csrf.token_manager'),
            new Reference('twig'),
            new Reference('router'),
            '@PhilUserBlocks/layout.html.twig',
            new Reference(InstanceBlocks::class),
        ], $container->getDefinition(SettingsController::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(SettingsController::class)->getTag('controller.service_arguments'));
        self::assertTrue($container->getDefinition(SettingsController::class)->isPublic());
        self::assertSame(CurrentMember::class, (string) $container->getAlias(CurrentMemberInterface::class));
        self::assertSame([[]], $container->getDefinition(UserBlocksPrivacy::class)->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $container->getDefinition(UserBlocksPrivacy::class)->getTag('phil_privacy.eraser'));
    }

    public function testTheApplicationMayNameTheMember(): void
    {
        $container = $this->load([['settings' => ['enabled' => true, 'current_member' => 'app.member']]]);

        self::assertSame('app.member', (string) $container->getAlias(CurrentMemberInterface::class));
        self::assertFalse($container->hasDefinition(CurrentMember::class));
    }

    public function testThePrivacyRequestsFollowAStoreOfTheApplication(): void
    {
        $container = $this->container(['instance' => ['enabled' => false]]);
        $store = new InMemoryUserBlocksStore();
        $lifts = new InMemoryInstanceBlocksStore();
        $store->save(new Restriction('member-1', Target::member('member-2'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01')));
        $lifts->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Ignore, new DateTimeImmutable('2026-12-01')));
        $lifts->lift('member-1', Target::domain('spam.example'));
        $container->register('app.store', InMemoryUserBlocksStore::class)->setSynthetic(true)->setPublic(true);
        $container->register('app.lifts', InMemoryInstanceBlocksStore::class)->setSynthetic(true)->setPublic(true);
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->setAlias(UserBlocksStoreInterface::class, 'app.store')->setPublic(true);
                $container->setAlias(InstanceBlocksStoreInterface::class, 'app.lifts')->setPublic(true);
                $container->getDefinition(UserBlocksPrivacy::class)->setPublic(true);
            }
        });
        $container->compile(true);
        $container->set('app.store', $store);
        $container->set('app.lifts', $lifts);

        $privacy = $container->get(UserBlocksPrivacy::class);
        self::assertInstanceOf(UserBlocksPrivacy::class, $privacy);
        $subject = DataSubject::fromString('member-1');

        self::assertSame(['restrictions', 'instance_lifts'], array_keys($privacy->export($subject)));
        $privacy->erase($subject);
        self::assertSame([], $store->restrictionsOf('member-1'));
        self::assertSame([], $lifts->liftedBy(['member-1']), 'The lifts stay in the store once the option is off.');
    }

    public function testTheDoctrineStoreCanBeNamed(): void
    {
        self::assertSame(DbalUserBlocksStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(UserBlocksStoreInterface::class));
    }

    public function testTheConnectionAndThePrefix(): void
    {
        $container = $this->load([['connection' => 'community', 'table_prefix' => 'club_']]);
        $connection = new Reference('doctrine.dbal.community_connection');

        self::assertEquals([$connection, 'club_'], $container->getDefinition(DbalUserBlocksStore::class)->getArguments());
        self::assertEquals([$connection, 'club_'], $container->getDefinition(UserBlocksSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'community']], $container->getDefinition(UserBlocksSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference(UserBlocksStoreInterface::class), 'club_', new Reference(InstanceBlocksStoreInterface::class)], $container->getDefinition(UserBlocksPrivacy::class)->getArguments());
        self::assertEquals([$connection, 'club_'], $container->getDefinition(DbalInstanceBlocksStore::class)->getArguments());
    }

    public function testTheStoreInMemoryForTests(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryUserBlocksStore::class, (string) $container->getAlias(UserBlocksStoreInterface::class));
        self::assertTrue($container->getAlias(UserBlocksStoreInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryUserBlocksStore::class));
        self::assertSame(InMemoryInstanceBlocksStore::class, (string) $container->getAlias(InstanceBlocksStoreInterface::class));
        self::assertTrue($container->getAlias(InstanceBlocksStoreInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryInstanceBlocksStore::class));
        self::assertFalse($container->hasDefinition(DbalInstanceBlocksStore::class));
        self::assertFalse($container->hasDefinition(DbalUserBlocksStore::class));
        self::assertFalse($container->hasDefinition(UserBlocksSchemaListener::class));
        self::assertFalse($container->hasDefinition(UserBlocksPrivacy::class));
    }

    public function testTheMeasuresOfTheInstanceCanBeTurnedOff(): void
    {
        $container = $this->load([['instance' => ['enabled' => false], 'settings' => ['enabled' => true, 'layout' => 'base.html.twig']]]);

        self::assertFalse($container->hasDefinition(InstanceBlocks::class));
        self::assertFalse($container->hasDefinition(InstanceAwareUserBlocksStore::class));
        self::assertFalse($container->hasDefinition(InstanceBlocksCommand::class));
        self::assertEquals(new Reference(UserBlocksStoreInterface::class), $container->getDefinition(UserBlocks::class)->getArgument(0));
        self::assertEquals([new Reference(UserBlocksStoreInterface::class), 'phil_user_blocks_', new Reference(InstanceBlocksStoreInterface::class)], $container->getDefinition(UserBlocksPrivacy::class)->getArguments());
        self::assertSame('base.html.twig', $container->getDefinition(SettingsController::class)->getArgument(7));
        self::assertNull($container->getDefinition(SettingsController::class)->getArgument(8));
    }

    public function testTheMeasuresOfTheInstanceCountForEveryMemberUntilOneLiftsThem(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->compile(true);

        $instance = $container->get(InstanceBlocks::class);
        $blocks = $container->get(UserBlocks::class);
        self::assertInstanceOf(InstanceBlocks::class, $instance);
        self::assertInstanceOf(UserBlocks::class, $blocks);
        $instance->take(Target::domain('spam.example'), RestrictionLevel::Ignore);
        $content = new Content('member-2', 'hello', domains: ['spam.example']);

        self::assertTrue($blocks->viewerFilter('member-1')->decide($content, Context::Feed)->isHidden());
        $instance->liftFor('member-1', Target::domain('spam.example'));
        self::assertTrue($blocks->viewerFilter('member-1')->decide($content, Context::Feed)->isShown());
        self::assertSame(['member-1'], $blocks->recipientsToNotify($content, ['member-1', 'member-3']));
    }

    public function testThePrivacyCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => ['enabled' => false]]])->hasDefinition(UserBlocksPrivacy::class));
    }

    public function testTheScheduleOfThePurge(): void
    {
        $container = $this->load([['purge' => ['schedule' => ['enabled' => true, 'every' => '6 hours', 'time' => '01:30']]]]);

        self::assertSame(['6 hours', '01:30'], $container->getDefinition(UserBlocksSchedule::class)->getArguments());
        self::assertSame([['name' => 'phil_user_blocks']], $container->getDefinition(UserBlocksSchedule::class)->getTag('scheduler.schedule_provider'));
    }

    public function testTheDefaultSchedule(): void
    {
        self::assertSame(['1 day', '04:00'], $this->load([['purge' => ['schedule' => true]]])->getDefinition(UserBlocksSchedule::class)->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'an unknown store' => [['store' => 'redis'], 'The value "redis" is not allowed for path "phil_user_blocks.store"'];
        yield 'an empty connection' => [['connection' => ''], 'The path "phil_user_blocks.connection" cannot contain an empty value'];
        yield 'a prefix in uppercase' => [['table_prefix' => 'Club_'], 'A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; "Club_" is not.'];
        yield 'a prefix that is not text' => [['table_prefix' => 12], 'A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; 12 is not.'];
        yield 'a period that is not one' => [['purge' => ['schedule' => ['every' => 'often']]], 'The period is a positive relative time, such as "1 day" or "6 hours"; "often" is not.'];
        yield 'a period backwards' => [['purge' => ['schedule' => ['every' => '-1 day']]], 'The period is a positive relative time, such as "1 day" or "6 hours"; "-1 day" is not.'];
        yield 'a period of nothing' => [['purge' => ['schedule' => ['every' => '0 days']]], 'The period is a positive relative time, such as "1 day" or "6 hours"; "0 days" is not.'];
        yield 'a period that is not text' => [['purge' => ['schedule' => ['every' => 3600]]], 'The period is a positive relative time, such as "1 day" or "6 hours"; 3600 is not.'];
        yield 'a time out of the day' => [['purge' => ['schedule' => ['time' => '24:00']]], 'The time is HH:MM, in UTC; "24:00" is not.'];
        yield 'a time with seconds' => [['purge' => ['schedule' => ['time' => '04:00:00']]], 'The time is HH:MM, in UTC; "04:00:00" is not.'];
        yield 'a time that is not text' => [['purge' => ['schedule' => ['time' => 4]]], 'The time is HH:MM, in UTC; 4 is not.'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrongConfigurations')]
    public function testAWrongConfigurationStopsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheLastMinuteOfTheDayIsATime(): void
    {
        self::assertSame(['1 day', '23:59'], $this->load([['purge' => ['schedule' => ['time' => '23:59']]]])->getDefinition(UserBlocksSchedule::class)->getArguments());
    }

    public function testTheServiceKeepsItsMeasuresInTheTablesOfTheConnectionAndTellsTheEventDispatcher(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (UserBlocksTables::configure($connection->createSchemaManager()->introspectSchema(), 'club_')->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $events = new EventDispatcher();
        $added = [];
        $events->addListener(RestrictionAdded::class, static function (RestrictionAdded $event) use (&$added): void {
            $added[] = $event;
        });

        $container = $this->container(['connection' => 'community', 'table_prefix' => 'club_']);
        $container->set('doctrine.dbal.community_connection', $connection);
        // A service of the application, so that the optional reference finds it once the container is compiled.
        $container->register('event_dispatcher', EventDispatcher::class)->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('event_dispatcher', $events);

        $blocks = $container->get(UserBlocks::class);
        self::assertInstanceOf(UserBlocks::class, $blocks);
        $blocks->block('member-1', 'member-2');

        self::assertFalse($blocks->canInteract('member-2', 'member-1', Interaction::Reply));
        self::assertSame('member:member-2', $connection->fetchOne('SELECT target FROM club_restriction'));
        self::assertCount(1, $added);
        self::assertSame('member-1', $added[0]->owner);
    }

    public function testABlockAsksEachFeatureToUndoWhatTiesTheTwoMembers(): void
    {
        $severer = new class implements SeversOnBlockInterface {
            /** @var list<array{string, string}> */
            public array $severed = [];

            public function sever(string $blocker, string $blocked): void
            {
                $this->severed[] = [$blocker, $blocked];
            }
        };
        $container = $this->container(['store' => 'memory']);
        $container->register('app.follows', $severer::class)->setAutoconfigured(true)->setSynthetic(true)->setPublic(true);
        $container->register('event_dispatcher', EventDispatcher::class)->setPublic(true);
        $container->addCompilerPass(new RegisterListenersPass());
        $container->compile(true);
        $container->set('app.follows', $severer);

        $blocks = $container->get(UserBlocks::class);
        self::assertInstanceOf(UserBlocks::class, $blocks);
        $blocks->mute('member-1', 'member-3');
        $blocks->block('member-1', 'member-2');

        self::assertSame([['member-1', 'member-2']], $severer->severed);
    }

    public function testTheServiceRunsWithoutAnEventDispatcher(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->compile(true);

        $blocks = $container->get(UserBlocks::class);
        self::assertInstanceOf(UserBlocks::class, $blocks);
        $blocks->mute('member-1', 'member-2');

        self::assertCount(1, $blocks->restrictionsOf('member-1'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function container(array $config): ContainerBuilder
    {
        $bundle = new PhilUserBlocksBundle();
        $container = new ContainerBuilder();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $container->registerExtension($extension);
        $container->loadFromExtension('phil_user_blocks', $config);

        $bundle->build($container);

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
        $extension = new PhilUserBlocksBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
