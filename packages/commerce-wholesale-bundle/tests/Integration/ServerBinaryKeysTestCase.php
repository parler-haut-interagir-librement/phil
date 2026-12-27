<?php

declare(strict_types=1);

namespace Phil\CommerceWholesaleBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceWholesaleBundle\Domain\Model\CreditAccount;
use Phil\CommerceWholesaleBundle\Domain\Model\CustomerGroup;
use Phil\CommerceWholesaleBundle\Domain\Model\Membership;
use Phil\CommerceWholesaleBundle\Domain\Model\Receivable;
use Phil\CommerceWholesaleBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceWholesaleBundle\Infrastructure\Doctrine\DoctrineWholesaleRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * Buyers whose identifiers differ by case or accent on a real server read from the environment: each has their own
 * account, group and receivables, and the tables of the version before are migrated with their rows kept.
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

    public function testBuyersWhoseIdentifiersAreAlmostTheSameHaveTheirOwnCreditAndGroup(): void
    {
        $entityManager = $this->fresh();
        $repository = new DoctrineWholesaleRepository($entityManager);
        $buyers = ['Ann' => 'A-1', 'ann' => 'a-1', 'ánn' => 'B-1'];

        foreach ($buyers as $buyer => $number) {
            $this->store($entityManager, $number, $buyer);
        }

        foreach ($buyers as $buyer => $number) {
            self::assertSame($buyer, $repository->findAccount($buyer)?->buyer);
            self::assertSame($buyer, $repository->membershipOf($buyer)?->buyer);
            self::assertSame([$number], array_map(static fn (Receivable $receivable): string => $receivable->orderNumber, $repository->receivablesOf($buyer)));
        }

        foreach (['ANN', 'ann '] as $buyer) {
            self::assertNull($repository->findAccount($buyer), \sprintf('"%s"', $buyer));
            self::assertNull($repository->membershipOf($buyer), \sprintf('"%s"', $buyer));
            self::assertSame([], $repository->receivablesOf($buyer), \sprintf('"%s"', $buyer));
        }
    }

    /**
     * One entity of each kind for this order and this person, flushed.
     */
    private function store(EntityManager $entityManager, string $orderNumber, string $person): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $cad = Currency::of('CAD');
        $group = CustomerGroup::of('group-'.bin2hex($person), 'Shops', $cad);
        $account = CreditAccount::open($person, Money::of(100_000, $cad), 30);

        foreach ([$group, $account, Membership::of($person, $group), Receivable::of($account, $orderNumber, 'pay-'.bin2hex($orderNumber), Money::of(500, $cad), $at)] as $entity) {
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
