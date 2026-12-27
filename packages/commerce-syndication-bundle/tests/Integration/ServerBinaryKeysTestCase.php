<?php

declare(strict_types=1);

namespace Phil\CommerceSyndicationBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceSyndicationBundle\Domain\Model\LedgerEntry;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerReturn;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerShipment;
use Phil\CommerceSyndicationBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceSyndicationBundle\Infrastructure\Doctrine\DoctrineSyndicationRepository;
use Phil\CommerceSyndicationBundle\Tests\Unit\Support\Partners;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * The orders `A-1` and `a-1` of one partner on a real server read from the environment: their ledger entries, parcels and
 * returns are kept apart, and the tables of the version before are migrated with their rows kept.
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

    public function testOrdersWhoseNumbersDifferByCaseHaveTheirOwnLedgerParcelsAndReturns(): void
    {
        $entityManager = $this->fresh();
        $repository = new DoctrineSyndicationRepository($entityManager);
        $this->store($entityManager, 'A-1', 'Ann');
        self::assertNull($repository->findEntry('partner', 'a-1'));

        $this->store($entityManager, 'a-1', 'ann');

        foreach (['A-1', 'a-1'] as $number) {
            self::assertSame($number, $repository->findEntry('partner', $number)?->orderNumber);
            self::assertSame([$number, $number], array_map(static fn (LedgerEntry $entry): string => $entry->orderNumber, $repository->entriesOf('partner', $number)));
            self::assertSame([$number], array_map(static fn (PartnerShipment $shipment): string => $shipment->orderNumber, $repository->shipmentsOf('partner', $number)));
            self::assertSame([$number], array_map(static fn (PartnerReturn $return): string => $return->orderNumber, $repository->returnsOf('partner', $number)));
        }
    }

    /**
     * One entity of each kind for this order and this person, flushed.
     */
    private function store(EntityManager $entityManager, string $orderNumber, string $person): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $cad = Currency::of('CAD');
        $partner = Partners::supplier('partner');

        foreach ([
            LedgerEntry::of($partner, $orderNumber, Money::of(-700, $cad), $at),
            LedgerEntry::credit($partner, $orderNumber, 'R-'.$person, Money::of(100, $cad), $at, [['sku' => 'TEA', 'quantity' => 1, 'unit_cost' => 100]]),
            PartnerShipment::of($partner, 'S-'.$person, $orderNumber, ['TEA' => 1], $at),
            PartnerReturn::request($partner, 'R-'.$person, $orderNumber, $cad, ['TEA' => 1], $at),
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
