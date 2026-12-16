<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Application\Contract\RoomInventory;
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Application\Message\PurgeEndedEvents;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\IntakePolicy;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use Phil\LodgingBundle\Infrastructure\Console\PurgeCommand;
use Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingSchemaListener;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory;
use Phil\LodgingBundle\Infrastructure\Messenger\PurgeEndedEventsHandler;
use Phil\LodgingBundle\Infrastructure\Privacy\LodgingPrivacy;
use Phil\LodgingBundle\Infrastructure\Scheduler\LodgingSchedule;
use Phil\LodgingBundle\PhilLodgingBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilLodgingBundle::class)]
final class PhilLodgingBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_lodging', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_lodging.enabled'));
        self::assertFalse($container->hasDefinition(Lodging::class));
        self::assertFalse($container->hasAlias(LodgingStore::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');

        self::assertTrue($container->getParameter('phil_lodging.enabled'));
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_lodging.clock')->getFactory());
        self::assertSame(InMemoryRoomInventory::class, (string) $container->getAlias(RoomInventory::class));
        self::assertTrue($container->getAlias(RoomInventory::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryRoomInventory::class));
        self::assertSame(DbalLodgingStore::class, (string) $container->getAlias(LodgingStore::class));
        self::assertTrue($container->getAlias(LodgingStore::class)->isPublic());
        self::assertEquals([$connection, 'phil_lodging_'], $container->getDefinition(DbalLodgingStore::class)->getArguments());
        self::assertEquals([$connection, 'phil_lodging_'], $container->getDefinition(LodgingSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(LodgingSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame([[], 3], $container->getDefinition('phil_lodging.intake_policy')->getArguments());
        self::assertSame(IntakePolicy::class, $container->getDefinition('phil_lodging.intake_policy')->getClass());
        self::assertEquals([
            new Reference(LodgingStore::class),
            new Reference(RoomInventory::class),
            new Reference('phil_lodging.clock'),
            new Reference('phil_lodging.intake_policy'),
            30,
        ], $container->getDefinition(Lodging::class)->getArguments());
        self::assertTrue($container->getDefinition(Lodging::class)->isPublic());
        self::assertEquals([new Reference(Lodging::class)], $container->getDefinition(PurgeEndedEventsHandler::class)->getArguments());
        self::assertSame([['handles' => PurgeEndedEvents::class]], $container->getDefinition(PurgeEndedEventsHandler::class)->getTag('messenger.message_handler'));
        self::assertEquals([new Reference(Lodging::class)], $container->getDefinition(PurgeCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:lodging:purge', 'description' => 'Removes the stays and beds of the events that ended']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(LodgingSchedule::class));
        self::assertEquals([new Reference(DbalLodgingStore::class), ['phil_lodging_stay', 'phil_lodging_bed']], $container->getDefinition(LodgingPrivacy::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(LodgingPrivacy::class)->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $container->getDefinition(LodgingPrivacy::class)->getTag('phil_privacy.eraser'));
    }

    public function testTheIntakeAndThePurge(): void
    {
        $container = $this->load([['needs' => ['step_free', 'no_upper_bunk'], 'roommates' => 0, 'purge' => ['after_days' => 0], 'inventory' => 'app.rooms']]);

        self::assertSame([[LodgingNeed::StepFree, LodgingNeed::NoUpperBunk], 0], $container->getDefinition('phil_lodging.intake_policy')->getArguments());
        self::assertSame(0, $container->getDefinition(Lodging::class)->getArgument(4));
        self::assertSame('app.rooms', (string) $container->getAlias(RoomInventory::class));
    }

    public function testTheConnectionAndThePrefix(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'events', 'table_prefix' => 'club_']]);
        $connection = new Reference('doctrine.dbal.events_connection');

        self::assertEquals([$connection, 'club_'], $container->getDefinition(DbalLodgingStore::class)->getArguments());
        self::assertEquals([$connection, 'club_'], $container->getDefinition(LodgingSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'events']], $container->getDefinition(LodgingSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference(DbalLodgingStore::class), ['club_stay', 'club_bed']], $container->getDefinition(LodgingPrivacy::class)->getArguments());
    }

    public function testTheStoreInMemoryForTests(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryLodgingStore::class, (string) $container->getAlias(LodgingStore::class));
        self::assertTrue($container->getAlias(LodgingStore::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryLodgingStore::class));
        self::assertFalse($container->hasDefinition(DbalLodgingStore::class));
        self::assertFalse($container->hasDefinition(LodgingSchemaListener::class));
        self::assertFalse($container->hasDefinition(LodgingPrivacy::class));
    }

    public function testThePrivacyCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => ['enabled' => false]]])->hasDefinition(LodgingPrivacy::class));
    }

    public function testTheScheduleOfThePurge(): void
    {
        $container = $this->load([['purge' => ['schedule' => ['enabled' => true, 'every' => '6 hours', 'time' => '01:30']]]]);

        self::assertSame(['6 hours', '01:30'], $container->getDefinition(LodgingSchedule::class)->getArguments());
        self::assertSame([['name' => 'phil_lodging']], $container->getDefinition(LodgingSchedule::class)->getTag('scheduler.schedule_provider'));
    }

    public function testTheDefaultSchedule(): void
    {
        self::assertSame(['1 day', '04:00'], $this->load([['purge' => ['schedule' => true]]])->getDefinition(LodgingSchedule::class)->getArguments());
    }

    public function testTheLastMinuteOfTheDayIsATime(): void
    {
        self::assertSame(['1 day', '23:59'], $this->load([['purge' => ['schedule' => ['time' => '23:59']]]])->getDefinition(LodgingSchedule::class)->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'an unknown store' => [['store' => 'redis'], 'The value "redis" is not allowed for path "phil_lodging.store"'];
        yield 'an empty connection' => [['connection' => ''], 'The path "phil_lodging.connection" cannot contain an empty value'];
        yield 'an empty inventory' => [['inventory' => ''], 'The path "phil_lodging.inventory" cannot contain an empty value'];
        yield 'a prefix in uppercase' => [['table_prefix' => 'Club_'], 'A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; "Club_" is not.'];
        yield 'a prefix that is not text' => [['table_prefix' => 12], 'A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; 12 is not.'];
        yield 'an unknown need' => [['needs' => ['snoring']], 'The value "snoring" is not allowed for path "phil_lodging.needs.0"'];
        yield 'negative roommates' => [['roommates' => -1], 'The value -1 is too small for path "phil_lodging.roommates"'];
        yield 'too many roommates' => [['roommates' => 11], 'The value 11 is too big for path "phil_lodging.roommates"'];
        yield 'a purge before the end' => [['purge' => ['after_days' => -1]], 'The value -1 is too small for path "phil_lodging.purge.after_days"'];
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

    public function testTheServiceKeepsItsStaysInTheTablesOfTheConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (LodgingTables::configure($connection->createSchemaManager()->introspectSchema(), 'club_')->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $container = $this->container(['connection' => 'events', 'table_prefix' => 'club_', 'needs' => ['quiet']]);
        $container->set('doctrine.dbal.events_connection', $connection);
        $container->compile(true);

        $lodging = $container->get(Lodging::class);
        self::assertInstanceOf(Lodging::class, $lodging);
        $lodging->open('gn', '2027-06-13');
        $lodging->register(new Stay('gn', 'g1', StayDates::of('2027-06-11', '2027-06-13'), [LodgingNeed::Quiet]));

        self::assertSame('quiet', $connection->fetchOne('SELECT needs FROM club_stay'));

        $this->expectException(InvalidLodging::class);
        $lodging->register(new Stay('gn', 'g2', StayDates::of('2027-06-11', '2027-06-13'), [LodgingNeed::StepFree]));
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

    /**
     * @param array<string, mixed> $config
     */
    private function container(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->extension());
        $container->loadFromExtension('phil_lodging', $config);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilLodgingBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
