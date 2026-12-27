<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceLogisticsBundle\Domain\Cost\CostEntryKind;
use Phil\CommerceLogisticsBundle\Domain\Document\ShippingDocumentKind;
use Phil\CommerceLogisticsBundle\Domain\Model\CostEntry;
use Phil\CommerceLogisticsBundle\Domain\Model\CostLayer;
use Phil\CommerceLogisticsBundle\Domain\Model\LineCancellation;
use Phil\CommerceLogisticsBundle\Domain\Model\Location;
use Phil\CommerceLogisticsBundle\Domain\Model\PrintJob;
use Phil\CommerceLogisticsBundle\Domain\Model\Reservation;
use Phil\CommerceLogisticsBundle\Domain\Model\SerialNumber;
use Phil\CommerceLogisticsBundle\Domain\Model\Shipment;
use Phil\CommerceLogisticsBundle\Domain\Model\ShippingCost;
use Phil\CommerceLogisticsBundle\Domain\Model\ShippingDocument;
use Phil\CommerceLogisticsBundle\Domain\Model\ShippingWave;
use Phil\CommerceLogisticsBundle\Domain\Model\StockLevel;
use Phil\CommerceLogisticsBundle\Domain\Model\StockMovement;
use Phil\CommerceLogisticsBundle\Domain\Model\WaveAssignment;
use Phil\CommerceLogisticsBundle\Domain\Stock\MovementKind;
use Phil\CommerceLogisticsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceLogisticsBundle\Infrastructure\Doctrine\DoctrineLogisticsRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * The orders `A-1` and `a-1` on a real server read from the environment: their reservations, shipments, documents and costs
 * are kept apart, and the tables of the version before are migrated with their rows kept.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?EntityManager $entityManager = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->entityManager?->getConnection()->close();
        $this->entityManager = null;
    }

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $connection = $entityManager->getConnection();
        $before = $this->entityManager();
        $this->createTables($entityManager, $this->schema($before));
        $before->getConnection()->close();

        $this->store($entityManager, 'A-1', 'Ann');
        $this->store($entityManager, 'B-1', 'Zoe');
        $tables = array_map(static fn (string $class): string => $entityManager->getClassMetadata($class)->getTableName(), array_keys(BinaryKeysListener::FIELDS));
        $read = static fn (): array => array_map(static function (string $table) use ($connection): array {
            $rows = $connection->fetchAllAssociative('SELECT * FROM '.$table);
            sort($rows);

            return $rows;
        }, $tables);
        $rows = $read();
        self::assertNotContains([], $rows, 'every table holds rows before the migration');

        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertSame($rows, $read());

        foreach (BinaryKeysListener::FIELDS as $class => $fields) {
            $metadata = $entityManager->getClassMetadata($class);

            foreach ($fields as $field) {
                $column = $metadata->getColumnName($field);

                foreach (['a-1', 'ann', 'ánn'] as $value) {
                    self::assertSame([], $connection->fetchFirstColumn('SELECT '.$column.' FROM '.$metadata->getTableName().' WHERE '.$column.' = ?', [$value]), $class.'::'.$field);
                }
            }
        }

        $this->store($entityManager, 'a-1', 'ann');
        self::assertNotSame($rows, $read());
    }

    public function testOrdersWhoseNumbersDifferByCaseAreFulfilledApart(): void
    {
        $entityManager = $this->fresh();
        $repository = new DoctrineLogisticsRepository($entityManager);

        foreach (['A-1' => 'Ann', 'a-1' => 'ann'] as $number => $person) {
            $this->store($entityManager, $number, $person);
        }

        foreach (['A-1', 'a-1'] as $number) {
            self::assertSame([$number], array_map(static fn (Reservation $reservation): string => $reservation->orderNumber, $repository->reservationsOf($number)));
            self::assertSame([$number], array_map(static fn (Shipment $shipment): string => $shipment->orderNumber, $repository->shipmentsOf($number)));
            self::assertSame([$number], array_map(static fn (LineCancellation $cancellation): string => $cancellation->orderNumber, $repository->cancellationsOf($number)));
            self::assertSame([$number], array_map(static fn (ShippingCost $cost): string => $cost->orderNumber, $repository->costsOf($number)));
            self::assertSame([$number], array_map(static fn (PrintJob $job): string => $job->orderNumber, $repository->printJobsOf($number)));
            self::assertSame([$number], array_map(static fn (SerialNumber $serial): ?string => $serial->orderNumber(), $repository->serialsOfOrder($number)));
            self::assertSame($number, $repository->findDocument(ShippingDocumentKind::PickingSlip, $number, null)?->orderNumber);
            self::assertSame($number, $repository->assignmentOf($number)?->orderNumber);
        }

        self::assertNull($repository->assignmentOf('B-1'));
    }

    public function testTheCostsOfTwoOrdersAreNotSummedAsOne(): void
    {
        $entityManager = $this->fresh();

        foreach (['A-1' => 'Ann', 'a-1' => 'ann'] as $number => $person) {
            $this->store($entityManager, $number, $person);
        }

        $rows = new DoctrineLogisticsRepository($entityManager)->salesCost(new DateTimeImmutable('2026-12-01 00:00:00 UTC'), new DateTimeImmutable('2026-12-02 00:00:00 UTC'));

        self::assertEqualsCanonicalizing(['A-1', 'a-1'], array_column($rows, 'reference'));
    }

    /**
     * One entity of each kind for this order and this person, flushed.
     */
    private function store(EntityManager $entityManager, string $orderNumber, string $person): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $cad = Currency::of('CAD');
        $key = bin2hex($orderNumber);
        $location = Location::of('shop-'.$key, 'Shop');
        $level = StockLevel::of('TEA', $location);
        $wave = ShippingWave::plan('wave-'.$key, 'Monday', $at);
        $shipment = Shipment::forced($orderNumber, ['product:TEA' => 1], $at, $person, 'Salon');
        $serial = SerialNumber::of($level, 'SN-'.$key, $at);
        $serial->ship($orderNumber, $at);

        foreach ([
            $location,
            $level,
            $wave,
            $shipment,
            $serial,
            WaveAssignment::of($orderNumber, $wave),
            Reservation::backorder($orderNumber, $level, 1),
            LineCancellation::of($orderNumber, 'product:TEA', 1, $at),
            PrintJob::of($orderNumber, 'TEA', 1, $at),
            ShippingCost::of($shipment, 'Canada Post', 'expedited', Money::of(1_200, $cad), $at),
            ShippingDocument::pickingSlip('PS-'.$key, $orderNumber, $at),
            StockMovement::of($level, MovementKind::Shipped, -1, 0, $orderNumber, $at),
            CostEntry::shop('TEA', $location->code, CostEntryKind::Issued, -1, 0, Money::of(-500, $cad), $orderNumber, $at),
            CostEntry::owned('TEA', $location->code, CostEntryKind::Received, $person, 1, $cad, $orderNumber, $at),
            CostLayer::owned('TEA', $location->code, $person, 1, $cad, $at, $orderNumber),
        ] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * The module's tables created afresh: only those, since the server is shared with the tests of other packages.
     */
    private function fresh(): EntityManager
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager, $this->schema($entityManager));

        return $entityManager;
    }

    /**
     * Without the listener, the mapping is that of a version whose keys kept the default collation.
     */
    private function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url)), $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
            $this->entityManager = $entityManager;
        }

        return $entityManager;
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    private function createTables(EntityManager $entityManager, Schema $schema): void
    {
        $connection = $entityManager->getConnection();
        $manager = $connection->createSchemaManager();
        new SchemaTool($entityManager)->dropSchema($entityManager->getMetadataFactory()->getAllMetadata());

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }
    }
}
