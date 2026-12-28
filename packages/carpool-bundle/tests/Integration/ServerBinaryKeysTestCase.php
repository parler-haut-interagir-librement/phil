<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\CarpoolBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CarpoolBundle\Infrastructure\Doctrine\DoctrineCarpoolRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the events `Fall` and `fall` stay apart, with their rides, their requests and their waiting lists.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_carpool_event', 'phil_carpool_request', 'phil_carpool_ride', 'phil_carpool_waiting']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $carpool = new DoctrineCarpoolRepository($entityManager);
        self::assertNull($carpool->event('fall'));
        self::assertSame([[], [], 0, 0], [$carpool->rides('fall'), $carpool->waiting('fall'), $carpool->countRides('fall'), $carpool->countWaiting('fall')]);

        $carpool->addEvent($this->event('fall'));
        $entityManager->clear();

        self::assertSame(['Fall', 'fall'], [$carpool->event('Fall')?->id, $carpool->event('fall')?->id]);
        self::assertSame([[], [], []], [$carpool->ridesOf('ann', 'fall'), $carpool->requestsOf('bob', 'fall'), $carpool->waitingOf('eve', 'fall')]);

        $carpool->lock('fall', $carpool->removeEvent(...));
        $entityManager->clear();

        self::assertNull($carpool->event('fall'));
        self::assertSame(['Fall', 1, 1, 1], [$carpool->event('Fall')?->id, $carpool->countRides('Fall'), $carpool->countWaiting('Fall'), \count($carpool->requestsOf('bob', 'Fall'))]);
    }

    private function event(string $id): CarpoolEvent
    {
        return new CarpoolEvent($id, 'Convention', 'Gatineau', 'America/Toronto', $this->at('2027-03-01'), $this->at('2027-03-02'));
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $ride = new Ride('018f0000-0000-7000-8000-00000000000a', 'Fall', Direction::ToEvent, 'ann', new RideOffer($this->at('2027-03-01'), new Area('Hull'), 'The station', 3, 20, Money::of(500, Currency::of('CAD'))), $at);

        foreach ([$this->event('Fall'), $ride, new SeatRequest('018f0000-0000-7000-8000-00000000000b', $ride, 'bob', 1, $at), new WaitingPassenger('018f0000-0000-7000-8000-00000000000c', 'Fall', Direction::ToEvent, 'eve', new Area('Hull'), 1, $at)] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
