<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Application\Exception\StoredLodgingUnreadable;
use Phil\LodgingBundle\Domain\Exception\LodgingException;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables;
use Phil\LodgingBundle\Tests\Contract\LodgingStoreTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalLodgingStore::class)]
#[CoversClass(StoredLodgingUnreadable::class)]
final class DbalLodgingStoreTest extends LodgingStoreTestCase
{
    private const string PREFIX = 'app_lodging_';

    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (LodgingTables::configure(Schema::editor()->create(), self::PREFIX)->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testTheRowsAreWrittenAsTheTablesSay(): void
    {
        $store = $this->store();
        $store->saveEvent(new LodgingEvent('gn', '2027-06-13'));
        $store->saveStay(new Stay('gn', 'g1', StayDates::of('2027-06-11', '2027-06-13'), [LodgingNeed::NoUpperBunk, LodgingNeed::Quiet], ['g2'], ['r1']));
        $store->saveAssignment($this->bed('gn', 'g1'));

        self::assertSame([['id' => 'gn', 'ends_on' => '2027-06-13']], $this->connection->fetchAllAssociative('SELECT id, ends_on FROM app_lodging_event'));
        self::assertSame(
            [['event' => 'gn', 'guest' => 'g1', 'arrival' => '2027-06-11', 'departure' => '2027-06-13', 'needs' => 'no_upper_bunk,quiet', 'roommates' => '["g2"]', 'preferences' => '["r1"]']],
            $this->connection->fetchAllAssociative('SELECT event, guest, arrival, departure, needs, roommates, preferences FROM app_lodging_stay'),
        );
        self::assertSame(
            [['event' => 'gn', 'guest' => 'g1', 'room' => 'r1', 'bed' => 'b-g1', 'arrival' => '2027-06-11', 'departure' => '2027-06-13']],
            $this->connection->fetchAllAssociative('SELECT event, guest, room, bed, arrival, departure FROM app_lodging_bed'),
        );
    }

    public function testSavingTheSameValuesAgainKeepsOneRow(): void
    {
        $store = $this->store();
        $store->saveStay($this->stay('gn', 'g1'));
        $store->saveStay($this->stay('gn', 'g1'));
        $store->saveEvent(new LodgingEvent('gn', '2027-06-13'));
        $store->saveEvent(new LodgingEvent('gn', '2027-06-13'));

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM app_lodging_stay'));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM app_lodging_event'));
    }

    public function testADateWithATimeIsReadAsItsDay(): void
    {
        $this->connection->insert('app_lodging_event', ['id' => 'gn', 'ends_on' => '2027-06-13 00:00:00']);

        self::assertSame('2027-06-13', $this->store()->event('gn')?->endDate());
    }

    public function testTheDefaultPrefix(): void
    {
        foreach (LodgingTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        new DbalLodgingStore($this->connection)->saveEvent(new LodgingEvent('gn', '2027-06-13'));

        self::assertSame('gn', $this->connection->fetchOne('SELECT id FROM phil_lodging_event'));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function damagedRows(): iterable
    {
        $stay = ['event' => 'gn', 'guest' => 'g1', 'arrival' => '2027-06-11', 'departure' => '2027-06-13', 'needs' => '', 'roommates' => '[]', 'preferences' => '[]'];

        yield 'an unknown need' => ['stay', ['needs' => 'quiet,snores'] + $stay, 'Column "needs" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'roommates not in JSON' => ['stay', ['roommates' => '[g2'] + $stay, 'Column "roommates" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'roommates as an object' => ['stay', ['roommates' => '{"a":"g2"}'] + $stay, 'Column "roommates" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'roommates as a text' => ['stay', ['roommates' => '"g2"'] + $stay, 'Column "roommates" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'a roommate as a number' => ['stay', ['roommates' => '["g2",7]'] + $stay, 'Column "roommates" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'roommates nested' => ['stay', ['roommates' => '[["g2"]]'] + $stay, 'Column "roommates" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'preferences not in JSON' => ['stay', ['preferences' => 'r1'] + $stay, 'Column "preferences" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'a short date' => ['stay', ['arrival' => '2027-6-1'] + $stay, 'Column "arrival" of table "app_lodging_stay" holds a value the lodging bundle does not write.'];
        yield 'nights backwards' => ['stay', ['departure' => '2027-06-10'] + $stay, 'A row of table "app_lodging_stay" holds values the lodging bundle does not write.'];
        yield 'a wrong guest' => ['stay', ['guest' => 'g 1'] + $stay, 'A row of table "app_lodging_stay" holds values the lodging bundle does not write.'];
        yield 'a wrong bed' => ['bed', ['event' => 'gn', 'guest' => 'g1', 'room' => 'r1', 'bed' => 'b/1', 'arrival' => '2027-06-11', 'departure' => '2027-06-13'], 'A row of table "app_lodging_bed" holds values the lodging bundle does not write.'];
        yield 'a wrong departure' => ['bed', ['event' => 'gn', 'guest' => 'g1', 'room' => 'r1', 'bed' => 'b1', 'arrival' => '2027-06-11', 'departure' => 'soon'], 'Column "departure" of table "app_lodging_bed" holds a value the lodging bundle does not write.'];
        yield 'a wrong arrival' => ['bed', ['event' => 'gn', 'guest' => 'g1', 'room' => 'r1', 'bed' => 'b1', 'arrival' => '', 'departure' => '2027-06-13'], 'Column "arrival" of table "app_lodging_bed" holds a value the lodging bundle does not write.'];
        yield 'a wrong event' => ['event', ['id' => 'g n', 'ends_on' => '2027-06-13'], 'A row of table "app_lodging_event" holds values the lodging bundle does not write.'];
        yield 'a wrong end' => ['event', ['id' => 'gn', 'ends_on' => 'June'], 'Column "ends_on" of table "app_lodging_event" holds a value the lodging bundle does not write.'];
        yield 'an end that does not exist' => ['event', ['id' => 'gn', 'ends_on' => '2027-02-30'], 'A row of table "app_lodging_event" holds values the lodging bundle does not write.'];
    }

    /**
     * @param array<string, string> $row
     */
    #[DataProvider('damagedRows')]
    public function testADamagedRowIsRefused(string $table, array $row, string $message): void
    {
        $this->connection->insert('app_lodging_'.$table, $row);

        try {
            match ($table) {
                'stay' => $this->store()->stays('gn'),
                'bed' => $this->store()->assignments('gn'),
                default => $this->store()->events(),
            };
            self::fail('The row was read.');
        } catch (StoredLodgingUnreadable $storedLodgingUnreadable) {
            self::assertInstanceOf(LodgingException::class, $storedLodgingUnreadable);
            self::assertSame($message, $storedLodgingUnreadable->getMessage());
        }
    }

    public function testASingleNeedIsRead(): void
    {
        $this->connection->insert('app_lodging_stay', ['event' => 'gn', 'guest' => 'g1', 'arrival' => '2027-06-11', 'departure' => '2027-06-13', 'needs' => 'quiet', 'roommates' => '[]', 'preferences' => '[]']);

        self::assertSame([LodgingNeed::Quiet], $this->store()->stay('gn', 'g1')?->needs);
    }

    #[Override]
    protected function store(): LodgingStore
    {
        return new DbalLodgingStore($this->connection, self::PREFIX);
    }
}
