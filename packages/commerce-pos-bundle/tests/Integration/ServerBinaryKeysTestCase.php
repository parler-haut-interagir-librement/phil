<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Integration;

use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommercePosBundle\Domain\Model\CashierPin;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\HeldSale;
use Phil\CommercePosBundle\Domain\Model\Layaway;
use Phil\CommercePosBundle\Domain\Model\LineNote;
use Phil\CommercePosBundle\Domain\Model\Register;
use Phil\CommercePosBundle\Domain\Model\RegisterSale;
use Phil\CommercePosBundle\Domain\Model\SessionPayment;
use Phil\CommercePosBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommercePosBundle\Infrastructure\Doctrine\DoctrinePosRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * Cashiers and orders that differ by case or accent on a real server read from the environment: each cashier has their
 * own PIN, each order its own sale, and the tables of the version before are migrated with their rows kept.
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

    public function testCashiersWhoseIdentifiersAreAlmostTheSameHaveTheirOwnPin(): void
    {
        $entityManager = $this->fresh();
        $repository = new DoctrinePosRepository($entityManager);

        foreach (['Ann', 'ann', 'ánn'] as $user) {
            $repository->addCashierPin(CashierPin::of($user, 'hash of '.$user, new DateTimeImmutable('2026-12-01 10:00:00 UTC')));
        }

        $entityManager->flush();
        $entityManager->clear();

        foreach (['Ann', 'ann', 'ánn'] as $user) {
            self::assertSame($user, $repository->findCashierPin($user)?->user);
        }

        foreach (['ANN', 'ann '] as $user) {
            self::assertNull($repository->findCashierPin($user), \sprintf('"%s"', $user));
        }
    }

    public function testOrdersWhoseNumbersDifferByCaseAreKeptApartAtTheTill(): void
    {
        $entityManager = $this->fresh();
        $repository = new DoctrinePosRepository($entityManager);
        $this->store($entityManager, 'A-1', 'Ann');
        self::assertNull($repository->findHeld('a-1'));
        self::assertNull($repository->findLayaway('a-1'));
        self::assertSame([], $repository->lineNotesOf('a-1'));

        $this->store($entityManager, 'a-1', 'ann');

        foreach (['A-1' => 'Ann', 'a-1' => 'ann'] as $number => $person) {
            self::assertSame($person, $repository->findHeld($number)?->heldBy);
            self::assertSame($person, $repository->findLayaway($number)?->customer);
            self::assertSame([$number], array_map(static fn (LineNote $note): string => $note->orderNumber, $repository->lineNotesOf($number)));
        }
    }

    public function testLinesThatDifferByCaseHaveTheirOwnNote(): void
    {
        $entityManager = $this->fresh();
        $repository = new DoctrinePosRepository($entityManager);
        $repository->addLineNote(LineNote::of('A-1', 'product:TEA', 'No sugar'));
        $repository->addLineNote(LineNote::of('A-1', 'product:tea', 'Two sugars'));

        $entityManager->flush();
        $entityManager->clear();

        self::assertSame('Two sugars', $repository->findLineNote('A-1', 'product:tea')?->note());
    }

    /**
     * One entity of each kind for this order and this person, flushed.
     */
    private function store(EntityManager $entityManager, string $orderNumber, string $person): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $cad = Currency::of('CAD');
        $register = Register::of('till-'.bin2hex($orderNumber), 'Till', $cad);
        [$session, $float] = CashSession::open($register, $person, Money::of(10_000, $cad), $at);

        foreach ([
            $register,
            $session,
            $float,
            CashierPin::of($person, 'hash', $at),
            HeldSale::of($orderNumber, $register, 'Blue coat', $person, $at),
            Layaway::of($orderNumber, $person, $at, $at->add(new DateInterval('P30D'))),
            LineNote::of($orderNumber, 'product:TEA', 'No sugar'),
            RegisterSale::of($orderNumber, $session, $person, $at),
            SessionPayment::of('pay-'.bin2hex($orderNumber), $session, $orderNumber, 'cash', Money::of(500, $cad), null, $at),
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
