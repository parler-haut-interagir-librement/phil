<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\CarpoolBundle\Application\AreaLocator;
use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Application\Contract\EventAccess;
use Phil\CarpoolBundle\Application\Contract\MemberDirectory;
use Phil\CarpoolBundle\Application\Contract\MemberIdentity;
use Phil\CarpoolBundle\Application\Contract\MemberMeetings;
use Phil\CarpoolBundle\Application\Contract\MessageLinks;
use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Application\Message\PurgeEndedEvents;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Infrastructure\Console\PurgeCommand;
use Phil\CarpoolBundle\Infrastructure\Conversation\ConversationLinks;
use Phil\CarpoolBundle\Infrastructure\DependencyInjection\CarpoolServices;
use Phil\CarpoolBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\CarpoolBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CarpoolBundle\Infrastructure\Doctrine\DoctrineCarpoolRepository;
use Phil\CarpoolBundle\Infrastructure\Http\BoardController;
use Phil\CarpoolBundle\Infrastructure\Http\CarpoolPage;
use Phil\CarpoolBundle\Infrastructure\Http\RideController;
use Phil\CarpoolBundle\Infrastructure\Http\TeamController;
use Phil\CarpoolBundle\Infrastructure\Messenger\PurgeEndedEventsHandler;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolNotifier;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolSubjects;
use Phil\CarpoolBundle\Infrastructure\Privacy\CarpoolPrivacy;
use Phil\CarpoolBundle\Infrastructure\Scheduler\CarpoolSchedule;
use Phil\CarpoolBundle\Infrastructure\Security\SignedInMember;
use Phil\CarpoolBundle\Infrastructure\Security\VotedEventAccess;
use Phil\CarpoolBundle\Infrastructure\UserBlocks\BlockedMembers;
use Phil\CarpoolBundle\PhilCarpoolBundle;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Alias;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilCarpoolBundle::class)]
#[CoversClass(CarpoolServices::class)]
#[CoversClass(OptionalServicesPass::class)]
final class PhilCarpoolBundleTest extends TestCase
{
    private const array PAGES = [CarpoolPage::class, BoardController::class, RideController::class, TeamController::class];

    /** What an application with every optional package has. */
    private const array EVERYTHING = ['twig', 'router', 'translator', 'security.csrf.token_manager', Notifications::class, UserBlocksStoreInterface::class, 'scheduler.messenger_transport_factory'];

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load([$config], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCarpoolBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    /**
     * @param array<int, string>   $has
     * @param array<string, mixed> $config
     */
    private function processed(array $has, array $config = []): ContainerBuilder
    {
        $container = $this->load($config);

        foreach ($has as $id) {
            $container->register($id, stdClass::class);
        }

        new OptionalServicesPass()->process($container);

        return $container;
    }

    private function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_carpool', $this->extension()->getAlias());
    }

    public function testDisabledItRegistersNothing(): void
    {
        $container = $this->load(['enabled' => false]);

        self::assertFalse($container->getParameter('phil_carpool.enabled'));
        self::assertFalse($container->has(Rides::class));
        self::assertTrue($this->load()->getParameter('phil_carpool.enabled'));
    }

    public function testTheServicesByDefault(): void
    {
        $container = $this->load();
        $repository = new Reference(CarpoolRepository::class);
        $clock = new Reference('clock');
        $dispatcher = $this->optional('event_dispatcher');
        $meetings = $this->optional(MemberMeetings::class);
        $expected = [
            DoctrineCarpoolRepository::class => [new Reference('doctrine.orm.default_entity_manager')],
            SignedInMember::class => [$this->optional('security.token_storage')],
            VotedEventAccess::class => [$this->optional('security.authorization_checker')],
            BlockedMembers::class => [new Reference(UserBlocksStoreInterface::class), $clock],
            ConversationLinks::class => [new Reference('router')],
            CostSharing::class => ['CAD', '0.54'],
            AreaLocator::class => [null],
            CarpoolEvents::class => [$repository, $clock, 14],
            Rides::class => [$repository, new Reference(CostSharing::class), $clock, $dispatcher, 7],
            Seats::class => [$repository, $clock, $dispatcher, $meetings],
            WaitingList::class => [$repository, $clock, $dispatcher, $meetings],
            CarpoolBoard::class => [$repository, $clock, $this->optional(MemberDirectory::class), $meetings, $this->optional(MessageLinks::class)],
            PurgeEndedEventsHandler::class => [new Reference(CarpoolEvents::class)],
            PurgeCommand::class => [new Reference(CarpoolEvents::class)],
            CarpoolPrivacy::class => [$repository, new Reference(Rides::class), new Reference(Seats::class), new Reference(WaitingList::class)],
            CarpoolSubjects::class => [$repository, new Reference('translator'), $this->optional('router')],
            CarpoolPage::class => [$repository, new Reference(MemberIdentity::class), new Reference(EventAccess::class), new Reference('twig'), new Reference('router'), new Reference('security.csrf.token_manager'), '@PhilCarpool/layout.html.twig'],
            BoardController::class => [new Reference(CarpoolPage::class), new Reference(CarpoolBoard::class), new Reference(WaitingList::class), new Reference(AreaLocator::class), 7],
            RideController::class => [new Reference(CarpoolPage::class), new Reference(CarpoolBoard::class), new Reference(Rides::class), new Reference(Seats::class), $repository, new Reference(AreaLocator::class), new Reference(CostSharing::class)],
            TeamController::class => [new Reference(CarpoolPage::class), new Reference(CarpoolBoard::class), new Reference(WaitingList::class), new Reference(Rides::class)],
        ];

        foreach ($expected as $id => $arguments) {
            self::assertEquals($arguments, $container->getDefinition($id)->getArguments(), $id);
        }

        foreach ([CostSharing::class, AreaLocator::class, CarpoolEvents::class, Rides::class, Seats::class, WaitingList::class, CarpoolBoard::class, BoardController::class, RideController::class, TeamController::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        self::assertTrue($container->getAlias(CarpoolRepository::class)->isPublic());
        self::assertFalse($container->hasDefinition(CarpoolSchedule::class));
        self::assertFalse($container->hasAlias(MemberDirectory::class));
    }

    public function testTheTags(): void
    {
        $container = $this->load();

        self::assertSame([['handles' => PurgeEndedEvents::class]], $container->getDefinition(PurgeEndedEventsHandler::class)->getTag('messenger.message_handler'));
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertSame([['command' => 'phil:carpool:purge', 'description' => 'Deletes the rides, requests and waiting lists of the events that ended']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
        self::assertTrue($container->getDefinition(CarpoolPrivacy::class)->isAutoconfigured());
        self::assertTrue($container->getDefinition(CarpoolSubjects::class)->isAutoconfigured());
        self::assertSame(array_values(CarpoolNotifier::EVENTS), array_column($container->getDefinition(CarpoolNotifier::class)->getTag('kernel.event_listener'), 'event'));

        foreach ([BoardController::class, RideController::class, TeamController::class] as $controller) {
            self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'));
        }
    }

    public function testTheTypesOfTheNotifications(): void
    {
        [, , $types] = $this->load(['notifications' => ['seat_requested' => 'mine', 'ride_changed' => null]])->getDefinition(CarpoolNotifier::class)->getArguments();

        self::assertEquals([
            'seat_requested' => 'mine',
            'seat_proposed' => 'carpool.seat_proposed',
            'seat_accepted' => 'carpool.seat_accepted',
            'seat_declined' => 'carpool.seat_declined',
            'seat_withdrawn' => 'carpool.seat_withdrawn',
            'ride_changed' => null,
            'ride_cancelled' => 'carpool.ride_cancelled',
        ], $types);
        self::assertSame(array_keys(CarpoolNotifier::EVENTS), ['seat_requested', 'seat_proposed', 'seat_accepted', 'seat_declined', 'seat_withdrawn', 'ride_changed', 'ride_cancelled']);
        self::assertEquals([new Reference(Notifications::class), new Reference(NotificationTypes::class)], \array_slice($this->load()->getDefinition(CarpoolNotifier::class)->getArguments(), 0, 2));
    }

    public function testTheServicesOfTheApplication(): void
    {
        $container = $this->load(['entity_manager' => 'carpool', 'layout' => 'base.html.twig', 'max_seats' => 4, 'cost_sharing' => ['currency' => 'EUR', 'rate_per_km' => '0.52'], 'geocoder' => 'app.geocoder', 'identity' => 'app.identity', 'access' => 'app.access', 'directory' => 'app.directory', 'meetings' => 'app.meetings', 'messages' => 'app.messages', 'purge' => ['after_days' => 30]]);
        $aliases = [MemberIdentity::class => 'app.identity', EventAccess::class => 'app.access', MemberDirectory::class => 'app.directory', MemberMeetings::class => 'app.meetings', MessageLinks::class => 'app.messages'];

        self::assertSame($aliases, array_map(static fn (string $port): string => (string) $container->getAlias($port), array_combine(array_keys($aliases), array_keys($aliases))));

        foreach ([SignedInMember::class, VotedEventAccess::class, BlockedMembers::class, ConversationLinks::class] as $own) {
            self::assertFalse($container->hasDefinition($own), $own);
        }

        self::assertEquals([new Reference('doctrine.orm.carpool_entity_manager')], $container->getDefinition(DoctrineCarpoolRepository::class)->getArguments());
        self::assertSame(['EUR', '0.52'], $container->getDefinition(CostSharing::class)->getArguments());
        self::assertEquals([new Reference('app.geocoder')], $container->getDefinition(AreaLocator::class)->getArguments());
        self::assertSame([4, 4, 30, 'base.html.twig'], [$container->getDefinition(Rides::class)->getArgument(4), $container->getDefinition(BoardController::class)->getArgument(4), $container->getDefinition(CarpoolEvents::class)->getArgument(2), $container->getDefinition(CarpoolPage::class)->getArgument(6)]);
    }

    public function testTheScheduleOfThePurge(): void
    {
        $container = $this->processed(self::EVERYTHING, ['purge' => ['schedule' => ['time' => '23:59']]]);

        self::assertSame(['23:59'], $container->getDefinition(CarpoolSchedule::class)->getArguments());
        self::assertSame([['name' => 'phil_carpool']], $container->getDefinition(CarpoolSchedule::class)->getTag('scheduler.schedule_provider'));
        self::assertSame(['04:00'], $this->load(['purge' => ['schedule' => true]])->getDefinition(CarpoolSchedule::class)->getArguments());
    }

    public function testAScheduleNothingWouldRunStopsTheContainer(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('needs the scheduler and the messenger of FrameworkBundle');
        $this->processed(array_diff(self::EVERYTHING, ['scheduler.messenger_transport_factory']), ['purge' => ['schedule' => true]]);
    }

    public function testAnApplicationWithEverythingKeepsEverything(): void
    {
        $container = $this->processed(self::EVERYTHING);

        foreach ([...self::PAGES, BlockedMembers::class, ConversationLinks::class, CarpoolNotifier::class, CarpoolSubjects::class] as $service) {
            self::assertTrue($container->hasDefinition($service), $service);
        }

        self::assertSame(BlockedMembers::class, (string) $container->getAlias(MemberMeetings::class));
        self::assertSame(ConversationLinks::class, (string) $container->getAlias(MessageLinks::class));
    }

    /**
     * @return iterable<string, array{string, list<class-string>}>
     */
    public static function missing(): iterable
    {
        yield 'Twig' => ['twig', self::PAGES];
        yield 'the CSRF protection' => ['security.csrf.token_manager', self::PAGES];
        yield 'the router' => ['router', [...self::PAGES, ConversationLinks::class]];
        yield 'the translator' => ['translator', [...self::PAGES, CarpoolSubjects::class]];
        yield 'the notifications' => [Notifications::class, [CarpoolNotifier::class, CarpoolSubjects::class]];
        yield 'the blocks' => [UserBlocksStoreInterface::class, [BlockedMembers::class]];
    }

    /**
     * @param list<class-string> $removed
     */
    #[DataProvider('missing')]
    public function testWhatIsNotEnabledIsLeftOut(string $missing, array $removed): void
    {
        $container = $this->processed(array_diff(self::EVERYTHING, [$missing]));
        $left = array_filter([...self::PAGES, BlockedMembers::class, ConversationLinks::class, CarpoolNotifier::class, CarpoolSubjects::class], static fn (string $service): bool => !$container->hasDefinition($service));

        self::assertEqualsCanonicalizing($removed, array_values($left));
        self::assertSame($container->hasDefinition(BlockedMembers::class), $container->hasAlias(MemberMeetings::class));
        self::assertSame($container->hasDefinition(ConversationLinks::class), $container->hasAlias(MessageLinks::class));
        self::assertTrue($container->hasDefinition(Rides::class));
    }

    public function testThePortsOfTheApplicationStay(): void
    {
        $container = $this->processed([], ['meetings' => 'app.meetings', 'messages' => 'app.messages']);

        self::assertSame(['app.meetings', 'app.messages'], [(string) $container->getAlias(MemberMeetings::class), (string) $container->getAlias(MessageLinks::class)]);
        $disabled = new ContainerBuilder();
        $disabled->setAlias('kept', new Alias('service'));
        new OptionalServicesPass()->process($disabled);
        self::assertTrue($disabled->hasAlias('kept'));
    }

    public function testThePassRunsBeforeThoseThatCollectTheTags(): void
    {
        $container = new ContainerBuilder();
        new PhilCarpoolBundle()->build($container);
        $passes = array_values(array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => !str_starts_with($pass::class, 'Symfony\Component\DependencyInjection\Compiler')));

        self::assertCount(1, $passes);
        self::assertInstanceOf(OptionalServicesPass::class, $passes[0]);
    }

    public function testThePassRunsAtThePriorityOne(): void
    {
        $container = new ContainerBuilder();
        $before = self::createStub(CompilerPassInterface::class);
        $after = self::createStub(CompilerPassInterface::class);
        $container->addCompilerPass($after);
        $container->addCompilerPass($before, priority: 1);
        new PhilCarpoolBundle()->build($container);
        $passes = $container->getCompilerPassConfig()->getBeforeOptimizationPasses();
        $own = array_find_key($passes, static fn (object $pass): bool => $pass instanceof OptionalServicesPass);

        self::assertGreaterThan(array_search($before, $passes, true), $own);
        self::assertLessThan(array_search($after, $passes, true), $own);
    }

    public function testTheTablesAreMappedInTheEntityManagerConfigured(): void
    {
        $mappings = ['mappings' => ['PhilCarpoolBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => \dirname(__DIR__, 2).'/src/Domain/Model', 'prefix' => 'Phil\CarpoolBundle\Domain\Model']]];

        foreach ([[[], ['orm' => $mappings]], [[['entity_manager' => null]], ['orm' => $mappings]], [[['entity_manager' => 'first'], ['entity_manager' => 'carpool'], ['max_seats' => 4]], ['orm' => ['entity_managers' => ['carpool' => $mappings]]]]] as [$configs, $orm]) {
            $container = new ContainerBuilder();
            $doctrine = new DoctrineBundle()->getContainerExtension();
            self::assertInstanceOf(ExtensionInterface::class, $doctrine);
            $container->registerExtension($doctrine);
            $extension = $this->extension();
            $container->registerExtension($extension);

            foreach ($configs as $config) {
                $container->loadFromExtension('phil_carpool', $config);
            }

            self::assertInstanceOf(PrependExtensionInterface::class, $extension);
            $extension->prepend($container);
            self::assertEquals([$orm], $container->getExtensionConfig('doctrine'));
        }

        $without = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($without);
        self::assertSame([], $without->getExtensionConfig('doctrine'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'no seat' => [['max_seats' => 0], 'max_seats'];
        yield 'a bus' => [['max_seats' => 51], 'max_seats'];
        yield 'no entity manager' => [['entity_manager' => ''], 'entity_manager'];
        yield 'no layout' => [['layout' => ''], 'layout'];
        yield 'a currency in lowercase' => [['cost_sharing' => ['currency' => 'cad']], 'The currency is an ISO 4217 code'];
        yield 'a currency with a letter before' => [['cost_sharing' => ['currency' => 'XCAD']], 'The currency is an ISO 4217 code'];
        yield 'a currency with a letter after' => [['cost_sharing' => ['currency' => 'CADX']], 'The currency is an ISO 4217 code'];
        yield 'a currency with a line break' => [['cost_sharing' => ['currency' => "CAD\n"]], 'The currency is an ISO 4217 code'];
        yield 'a rate with its unit' => [['cost_sharing' => ['rate_per_km' => '0.54/km']], 'The rate per kilometre is a decimal in quotes'];
        yield 'a rate with a line break' => [['cost_sharing' => ['rate_per_km' => "0.54\n"]], 'The rate per kilometre is a decimal in quotes'];
        yield 'a currency that is a number' => [['cost_sharing' => ['currency' => 124]], 'The currency is an ISO 4217 code'];
        yield 'a currency that does not exist' => [['cost_sharing' => ['currency' => 'ZZZ']], 'is not an amount'];
        yield 'a rate that is a float' => [['cost_sharing' => ['rate_per_km' => 0.54]], 'The rate per kilometre is a decimal in quotes'];
        yield 'a negative rate' => [['cost_sharing' => ['rate_per_km' => '-0.54']], 'The rate per kilometre is a decimal in quotes'];
        yield 'a rate too precise' => [['cost_sharing' => ['rate_per_km' => '0.545']], 'is not an amount'];
        yield 'a purge before the last ride back' => [['purge' => ['after_days' => 6]], 'after_days'];
        yield 'a purge after a year' => [['purge' => ['after_days' => 367]], 'after_days'];
        yield 'no such time' => [['purge' => ['schedule' => ['time' => '24:00']]], 'The time of the purge is HH:MM'];
        yield 'a time read as a number' => [['purge' => ['schedule' => ['time' => 240]]], 'The time of the purge is HH:MM'];
        yield 'a time with a line break' => [['purge' => ['schedule' => ['time' => "04:00\n"]]], 'The time of the purge is HH:MM'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testTheConfigurationRefuses(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);
        $this->load($config);
    }

    public function testTheBoundsOfTheConfiguration(): void
    {
        self::assertSame(50, $this->load(['max_seats' => 50])->getDefinition(Rides::class)->getArgument(4));
        self::assertSame(1, $this->load(['max_seats' => 1])->getDefinition(Rides::class)->getArgument(4));
        self::assertSame(7, $this->load(['purge' => ['after_days' => 7]])->getDefinition(CarpoolEvents::class)->getArgument(2));
        self::assertSame(366, $this->load(['purge' => ['after_days' => 366]])->getDefinition(CarpoolEvents::class)->getArgument(2));
        self::assertSame(['JPY', '27'], $this->load(['cost_sharing' => ['currency' => 'JPY', 'rate_per_km' => '27']])->getDefinition(CostSharing::class)->getArguments());
    }

    public function testTheServicesAreGivenAsReferences(): void
    {
        self::assertContainsOnlyInstancesOf(Reference::class, $this->load()->getDefinition(PurgeCommand::class)->getArguments());
    }
}
