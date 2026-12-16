<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables;
use Phil\LodgingBundle\Tests\Contract\LodgingStoreTestCase;

/**
 * The contract of the store on a real server read from the environment, with what only a server shows: dates read back
 * as dates, identifiers apart by case, a save that changes nothing inside the application's transaction.
 */
abstract class ServerLodgingStoreTestCase extends LodgingStoreTestCase
{
    /** The tables of these tests only, since the server is shared with the tests of other packages. */
    protected const string PREFIX = 'phil_lodging_it_';

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testGuestsApartByCaseAreTwoGuests(): void
    {
        $store = $this->store();
        $store->saveStay(new Stay('gn', 'Guest-7', StayDates::of('2027-06-11', '2027-06-13')));
        $store->saveStay(new Stay('gn', 'guest-7', StayDates::of('2027-06-12', '2027-06-13')));

        self::assertSame(['Guest-7', 'guest-7'], array_map(static fn (Stay $stay): string => $stay->guest, $store->stays('gn')));
        self::assertSame('2027-06-11', $store->stay('gn', 'Guest-7')?->dates->arrivalDate());
    }

    public function testASaveThatChangesNothingKeepsTheApplicationsTransaction(): void
    {
        $store = $this->store();
        $connection = $this->connection();
        $store->saveEvent(new LodgingEvent('gn', '2027-06-13'));

        $connection->transactional(static function () use ($store): void {
            $store->saveEvent(new LodgingEvent('gn', '2027-06-13'));
            $store->saveEvent(new LodgingEvent('con', '2027-08-01'));
        });

        self::assertSame(['con', 'gn'], array_map(static fn (LodgingEvent $event): string => $event->id, $store->events()));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    #[Override]
    protected function store(): LodgingStore
    {
        return new DbalLodgingStore($this->connection(), self::PREFIX);
    }

    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $schema = LodgingTables::configure(Schema::editor()->create(), self::PREFIX, $connection->getDatabasePlatform());

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }
}
