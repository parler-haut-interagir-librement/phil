<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\PaymentLink;
use Phil\CommerceBundle\Domain\Model\Quote;
use Phil\CommerceBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineOrderRepository;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrinePaymentLinkRepository;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineQuoteRepository;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\AdjustmentsType;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\OrderLinesType;
use Phil\Money\Currency;
use PHPUnit\Framework\TestCase;

/**
 * The tables the ORM generates on a real server read from the environment: the wish lists of `Ann`, `ann`, `ANN` and
 * `ánn` are listed apart, and so are the orders `A-1` and `a-1`, and those of the customers `Ann` and `ann`.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testKeysThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $connection = $this->connection();

        foreach ([
            ['id' => bin2hex(random_bytes(18)), 'items' => '[]', 'version' => 1, 'name' => 'Gifts', 'created_at' => '2026-11-17 10:00:00', 'owner' => 'Ann'],
            ['id' => bin2hex(random_bytes(18)), 'items' => '[]', 'version' => 1, 'name' => 'Gifts', 'created_at' => '2026-11-17 10:00:00', 'owner' => 'ann'],
            ['id' => bin2hex(random_bytes(18)), 'items' => '[]', 'version' => 1, 'name' => 'Gifts', 'created_at' => '2026-11-17 10:00:00', 'owner' => 'ANN'],
            ['id' => bin2hex(random_bytes(18)), 'items' => '[]', 'version' => 1, 'name' => 'Gifts', 'created_at' => '2026-11-17 10:00:00', 'owner' => 'ánn'],
        ] as $row) {
            $connection->insert('phil_commerce_wish_list', $row);
        }

        foreach (['Ann', 'ann', 'ANN', 'ánn'] as $value) {
            self::assertSame([$value], $connection->fetchFirstColumn('SELECT owner FROM phil_commerce_wish_list WHERE owner = ?', [$value]), $value);
        }
    }

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $connection = $entityManager->getConnection();
        $this->createTables($this->schema($this->entityManager()));

        foreach (['A-1' => 'Ann', 'B-1' => 'ann'] as $number => $customer) {
            $this->placeOrder($entityManager, $number, $customer);
        }

        $read = static fn (): array => array_map(
            static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY 1'),
            ['order' => 'phil_commerce_order', 'link' => 'phil_commerce_payment_link', 'quote' => 'phil_commerce_quote'],
        );
        $rows = $read();
        self::assertSame([2, 2, 2], array_values(array_map(count(...), $rows)));

        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertSame($rows, $read());

        $entityManager->clear();
        $orders = new DoctrineOrderRepository($entityManager);
        $links = new DoctrinePaymentLinkRepository($entityManager);
        self::assertNull($orders->find('a-1'));
        self::assertSame([], $links->paymentLinksOf('a-1'));
        self::assertNull(new DoctrineQuoteRepository($entityManager)->findQuote('a-1'));

        foreach (['Ann' => ['A-1'], 'ann' => ['B-1'], 'ANN' => []] as $customer => $numbers) {
            self::assertSame($numbers, $connection->fetchFirstColumn('SELECT number FROM phil_commerce_order WHERE customer = ?', [$customer]), $customer);
            self::assertSame($numbers, $connection->fetchFirstColumn('SELECT order_number FROM phil_commerce_quote WHERE customer = ?', [$customer]), $customer);
        }

        $this->placeOrder($entityManager, 'a-1', 'ann');
        $entityManager->clear();

        foreach (['A-1', 'B-1', 'a-1'] as $number) {
            self::assertSame($number, $orders->find($number)?->number);
            self::assertSame([$number], array_map(static fn (PaymentLink $link): string => $link->orderNumber, $links->paymentLinksOf($number)));
        }
    }

    private function placeOrder(EntityManager $entityManager, string $number, string $customer): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $order = Order::open($number, Currency::of('CAD'));
        $order->assignCustomer($customer);

        $entityManager->persist($order);
        $entityManager->persist(PaymentLink::create($number, hash('sha256', $number), $at, $at->add(new DateInterval('P1D'))));
        $entityManager->persist(Quote::of($order, $customer, $at, $at->add(new DateInterval('P1D'))));
        $entityManager->flush();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * The bundle's tables, created afresh from the ORM's schema: only those, since the server is shared with the tests of
     * other packages.
     */
    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($this->schema($entityManager));

        return $entityManager->getConnection();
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

        $types = new DbalConfiguration()->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $types);

        foreach ([OrderLinesType::NAME => OrderLinesType::class, AdjustmentsType::NAME => AdjustmentsType::class] as $name => $type) {
            if (!$types->has($name)) {
                $types->register($name, $type);
            }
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

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    private function createTables(Schema $schema): void
    {
        self::assertInstanceOf(Connection::class, $this->connection);
        $manager = $this->connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $manager->createTable($table);
        }
    }
}
