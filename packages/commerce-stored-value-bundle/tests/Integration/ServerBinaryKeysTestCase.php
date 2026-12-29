<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * Holders, orders and keys that differ by case or accent on a real server read from the environment: each has its own
 * credit, its own cards and its own movements, and the tables of the version before are migrated with their rows kept.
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

    public function testHoldersWhoseIdentifiersAreAlmostTheSameHaveTheirOwnCredit(): void
    {
        $entityManager = $this->fresh();
        $credits = new StoreCredits(new DoctrineStoredValueRepository($entityManager));

        foreach (['Ann' => 1_000, 'ann' => 200, 'ánn' => 30] as $holder => $amount) {
            $credits->grant($holder, Money::of($amount, Currency::of('CAD')), new DateTimeImmutable('2026-12-01 10:00:00 UTC'));
            $entityManager->flush();
            $entityManager->clear();
        }

        foreach (['Ann' => 1_000, 'ann' => 200, 'ánn' => 30, 'ANN' => 0, 'ann ' => 0] as $holder => $amount) {
            self::assertSame($amount, $credits->balance($holder, Currency::of('CAD'))->minorUnits, \sprintf('"%s"', $holder));
        }
    }

    public function testOrdersWhoseNumbersDifferByCaseEachGetTheirCards(): void
    {
        $entityManager = $this->fresh();
        $server = new Server($entityManager);
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');

        foreach (['A-1', 'a-1'] as $number) {
            self::assertCount(3, $server->giftCards()->issueFor(Server::order($number), $at)->issued, $number);
        }

        self::assertCount(3, $server->repository()->cardsIssuedFor('a-1'));
    }

    public function testKeysThatDifferByCaseRecordTwoGrants(): void
    {
        $entityManager = $this->fresh();
        $credits = new StoreCredits(new DoctrineStoredValueRepository($entityManager));

        foreach (['return-A', 'return-a'] as $key) {
            $credits->grant('ann', Money::of(100, Currency::of('CAD')), new DateTimeImmutable('2026-12-01 10:00:00 UTC'), idempotencyKey: $key);
            $entityManager->flush();
            $entityManager->clear();
        }

        self::assertSame(200, $credits->balance('ann', Currency::of('CAD'))->minorUnits);
    }

    public function testErasingACustomerLeavesTheOneWhoseIdentifierIsAlmostTheSame(): void
    {
        $entityManager = $this->fresh();
        $repository = new DoctrineStoredValueRepository($entityManager);
        $credits = new StoreCredits($repository);
        $cad = Currency::of('CAD');
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');

        foreach (['Ann', 'ann'] as $holder) {
            $credits->grant($holder, Money::of(100, $cad), $at, 'Note of '.$holder, 'A-1');
            $entityManager->flush();
            $credits->grant($holder, Money::of(100, $cad), $at, orderNumber: 'no-receipt:'.$holder);
        }

        $entityManager->flush();
        $repository->eraseHolder('ann');
        $repository->eraseHolder('ann ');

        $entityManager->clear();

        self::assertSame([200, 0], [$credits->balance('Ann', $cad)->minorUnits, $credits->balance('ann', $cad)->minorUnits]);
        self::assertSame([['A-1', 'Note of Ann'], ['A-1', null], ['no-receipt:Ann', null], [null, null]], $this->sorted($entityManager->getConnection()->fetchAllNumeric('SELECT order_number, note FROM phil_commerce_stored_value_movement')));
        self::assertCount(2, $repository->balancesAt($at));
    }

    /**
     * @param list<list<mixed>> $rows
     *
     * @return list<list<mixed>> the rows by their JSON, so that no server's order of `NULL` matters
     */
    private function sorted(array $rows): array
    {
        usort($rows, static fn (array $left, array $right): int => json_encode($left, \JSON_THROW_ON_ERROR) <=> json_encode($right, \JSON_THROW_ON_ERROR));

        return $rows;
    }

    /**
     * One entity of each kind for this order and this person, flushed.
     */
    private function store(EntityManager $entityManager, string $orderNumber, string $person): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $credit = Instrument::storeCredit($person, Currency::of('CAD'), $at);
        $entityManager->persist($credit);
        $entityManager->persist($credit->credit(MovementKind::Granted, Money::of(1_000, Currency::of('CAD')), $at, $orderNumber, idempotencyKey: $orderNumber));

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
