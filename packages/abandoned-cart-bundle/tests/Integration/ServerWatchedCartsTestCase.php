<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartTables;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalWatchedCarts;
use Phil\AbandonedCartBundle\Tests\Unit\Infrastructure\MergesSavedCarts;
use Phil\AbandonedCartBundle\Tests\Unit\Infrastructure\WatchedCartsContract;

/**
 * The watched carts on a real server read from the environment: the contract of every store, the merge of two saves
 * of one cart, and the save that finds the row another connection inserted inside the application's transaction.
 */
abstract class ServerWatchedCartsTestCase extends WatchedCartsContract
{
    use MergesSavedCarts;

    /** @var list<Connection> */
    private array $connections = [];

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $connection = $this->connection();
        $schema = AbandonedCartTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform());
        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $manager->createTable($table);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->connections as $connection) {
            $connection->close();
        }

        $this->connections = [];
    }

    public function testASaveRacingAnotherConnectionKeepsTheTransactionAlive(): void
    {
        $application = $this->connection();
        $other = new DbalWatchedCarts($this->connection(fresh: true));
        $carts = new DbalWatchedCarts($application);

        $application->beginTransaction();
        $carts->find('C-1');
        $other->save(new WatchedCart('C-1', EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T09:00:00Z')));
        $carts->save(new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z')));
        $carts->save(new WatchedCart('C-2', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z')));

        $application->commit();

        self::assertSame('ann@example.org', $other->find('C-1')?->address->value);
        self::assertEquals(new DateTimeImmutable('2026-12-08T10:00:00Z'), $other->find('C-1')->lastActivityAt);
        self::assertNotNull($other->find('C-2'));
    }

    public function testSavingTheSameCartTwiceKeepsOneRow(): void
    {
        $cart = new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z'));

        // MySQL counts the rows an update changes, not those it matches: a save that changes nothing must not insert.
        $this->carts()->save($cart);
        $this->carts()->save($cart);

        self::assertEquals(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM '.AbandonedCartTables::WATCHES));
    }

    #[Override]
    protected function carts(): WatchedCarts
    {
        return new DbalWatchedCarts($this->connection());
    }

    private function connection(bool $fresh = false): Connection
    {
        if (!$fresh && [] !== $this->connections) {
            return $this->connections[0];
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connections[] = $connection;

        return $connection;
    }
}
