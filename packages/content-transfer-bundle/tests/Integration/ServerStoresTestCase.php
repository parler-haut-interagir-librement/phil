<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\Receipt;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferTables;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalReceiptStore;
use Phil\ContentTransferBundle\Tests\Fixture\MemorySite;
use Phil\ContentTransferBundle\Tests\Fixture\Packages;
use Phil\ContentTransferBundle\Tests\Fixture\PurgesReceipts;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The tables on a real server read from the environment: identifiers that differ by case, accent or trailing spaces
 * kept apart, a receipt in UTC to the second, a package of several megabytes kept whole, and a whole transfer
 * received, imported and received again as updates.
 */
abstract class ServerStoresTestCase extends TestCase
{
    use PurgesReceipts;

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testIdentifiersThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $map = new DbalIdentityMap($this->connection());

        $map->remember('site-a.example', new ItemRef('page', 'é'), 'r1');
        $map->remember('site-a.example', new ItemRef('page', 'e'), 'r2');
        $map->remember('site-a.example', new ItemRef('page', 'E'), 'r3');
        $map->remember('site-a.example', new ItemRef('page', 'e'), 'r4');

        self::assertSame('r1', $map->targetOf('site-a.example', new ItemRef('page', 'é')));
        self::assertSame('r4', $map->targetOf('site-a.example', new ItemRef('page', 'e')));
        self::assertSame('r3', $map->targetOf('site-a.example', new ItemRef('page', 'E')));
    }

    public function testIdentifiersThatDifferByTrailingSpacesAreKeptApart(): void
    {
        $map = new DbalIdentityMap($this->connection());

        $map->remember('site-a.example', new ItemRef('page', '42'), 'r1');
        $map->remember('site-a.example', new ItemRef('page', '42 '), 'r2');

        self::assertSame('r1', $map->targetOf('site-a.example', new ItemRef('page', '42')));
        self::assertSame('r2', $map->targetOf('site-a.example', new ItemRef('page', '42 ')));
    }

    public function testAReceiptAndALargePackageComeBackWhole(): void
    {
        $store = new DbalReceiptStore($this->connection());
        $package = '{"body": "'.str_repeat('é', 1024 * 1024).'"}';
        $store->add(new Receipt('01JD5Z0000000000000000000A', 'site-a.example', 'site-a', str_repeat('a', 64), new DateTimeImmutable('2026-06-01 10:00:00.5 UTC'), new DateTimeImmutable('2026-06-02 08:00:00 UTC'), 3, true), $package);

        $found = $store->find('01JD5Z0000000000000000000A');

        self::assertNotNull($found);
        self::assertSame('2026-06-01 10:00:00 UTC', $found->exportedAt->format('Y-m-d H:i:s T'));
        self::assertSame(3, $found->items);
        self::assertTrue($found->allowLocalhost);
        self::assertSame($package, $store->package('01JD5Z0000000000000000000A'));
    }

    public function testAWholeTransfer(): void
    {
        $target = new MemorySite();
        $transfers = new ContentTransfers(new DbalReceiptStore($this->connection()), $target, new DbalIdentityMap($this->connection()), new MockClock(), Rules::defaults(), true);

        $first = $transfers->receive(Packages::json(), 'site-a', 'site-a.example');
        self::assertSame(3, $transfers->import($first->id)->count(Action::Create));

        $second = $transfers->receive(Packages::json(), 'site-a', 'site-a.example');
        self::assertSame(3, $transfers->import($second->id)->count(Action::Update));
        self::assertSame(['update' => 3], new DbalReceiptStore($this->connection())->find($second->id)?->counts);
    }

    #[Override]
    protected function store(): ReceiptStoreInterface
    {
        return new DbalReceiptStore($this->connection());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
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
        $manager = $connection->createSchemaManager();

        foreach ([ContentTransferTables::IDENTITIES, ContentTransferTables::RECEIPTS] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        foreach (ContentTransferTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }
}
