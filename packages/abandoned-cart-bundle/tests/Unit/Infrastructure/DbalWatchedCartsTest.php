<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\DB2Platform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartTables;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalWatchedCarts;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\Row;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\RecordingMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use UnexpectedValueException;

#[CoversClass(DbalWatchedCarts::class)]
#[CoversClass(AbandonedCartTables::class)]
#[CoversClass(Row::class)]
#[CoversClass(WatchedCart::class)]
final class DbalWatchedCartsTest extends WatchedCartsContract
{
    use MergesSavedCarts;

    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = self::connection();
    }

    public function testADateTheTableHoldsInAnotherFormIsRefused(): void
    {
        $this->connection->insert(AbandonedCartTables::WATCHES, ['order_number' => 'C-1', 'address' => 'ann@example.org', 'last_activity_at' => '2026-12-08 10:00:00']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('"2026-12-08 10:00:00" in the column last_activity_at is not a date.');

        $this->carts()->find('C-1');
    }

    public function testASecondSaveOfANewCartLandsAsAnUpdate(): void
    {
        $first = new DbalWatchedCarts($this->connection);
        $cart = new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z'));
        $first->save($cart);
        $this->connection->delete(AbandonedCartTables::WATCHES, ['order_number' => 'C-1']);
        $first->save($cart);
        $cart->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T11:00:00Z'));
        $first->save($cart);

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.AbandonedCartTables::WATCHES));
        self::assertSame('bob@example.org', $first->find('C-1')?->address->value);
    }

    public function testWithoutAnUpsertACartIsInsertedThenMerged(): void
    {
        [$connection, $recorder] = $this->recorded(new DB2Platform());
        $carts = new DbalWatchedCarts($connection);
        $cart = new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z'));
        $carts->save($cart);
        $cart->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T11:00:00Z'));
        $carts->save($cart);

        self::assertSame(['UPDATE', 'INSERT', 'UPDATE'], $this->verbs($recorder));
        self::assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM '.AbandonedCartTables::WATCHES));
        self::assertEquals($cart, $carts->find('C-1'));
    }

    public function testWithoutAnUpsertTheInsertThatLosesTheRaceIsMergedIntoTheWinnersRow(): void
    {
        [$connection, $recorder] = $this->recorded(new DB2Platform());
        $carts = new DbalWatchedCarts($connection);
        $recorder->beforeInsert = static function (DriverConnection $winner): void {
            $winner->exec("INSERT INTO phil_abandoned_cart_watches (order_number, address, last_activity_at, watch_end, ended_at) VALUES ('C-1', 'bob@example.org', '2026-12-08T12:00:00.000000Z', 'purchased', '2026-12-08T12:00:00.000000Z')");
        };

        $carts->save(new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z')));

        self::assertSame(['UPDATE', 'INSERT', 'UPDATE'], $this->verbs($recorder));

        $saved = $carts->find('C-1');

        self::assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM '.AbandonedCartTables::WATCHES));
        self::assertSame('ann@example.org', $saved?->address->value);
        self::assertSame(WatchEnd::Purchased, $saved->end);
        self::assertEquals(new DateTimeImmutable('2026-12-08T12:00:00Z'), $saved->lastActivityAt);
    }

    public function testOnSqliteACartIsSavedInOneUpsert(): void
    {
        [$connection, $recorder] = $this->recorded();
        $carts = new DbalWatchedCarts($connection);
        $carts->save(new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z')));

        self::assertCount(1, $recorder->statements);
        self::assertStringStartsWith('INSERT INTO phil_abandoned_cart_watches (order_number, address, last_activity_at, language, reminded_at, reopen_hash, reopen_until, unsubscribe_hash, unsubscribe_until, watch_end, ended_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (order_number) DO UPDATE SET ', $recorder->statements[0]);
    }

    public function testTheTablesAreAddedOnceAndBinaryOnMysql(): void
    {
        $schema = AbandonedCartTables::configure(Schema::editor()->create(), new MySQLPlatform());
        $again = AbandonedCartTables::configure($schema);

        self::assertEquals($schema, $again);
        self::assertSame('utf8mb4_bin', $schema->getTable(AbandonedCartTables::WATCHES)->getColumn('address')->getCollation());
        self::assertSame('utf8mb4_bin', $schema->getTable(AbandonedCartTables::CONSENTS)->getColumn('address')->getCollation());
        self::assertNull(AbandonedCartTables::configure(Schema::editor()->create())->getTable(AbandonedCartTables::WATCHES)->getColumn('address')->getCollation());
    }

    #[Override]
    protected function carts(): WatchedCarts
    {
        return new DbalWatchedCarts($this->connection);
    }

    /**
     * SQLite whose statements are recorded once its tables are made, under the platform given, its own by default.
     *
     * @return array{Connection, RecordingMiddleware}
     */
    private function recorded(?AbstractPlatform $platform = null): array
    {
        $recorder = new RecordingMiddleware($platform);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([$recorder]));
        $sqlite = new SQLitePlatform();

        foreach (AbandonedCartTables::configure(Schema::editor()->create(), $sqlite)->toSql($sqlite) as $sql) {
            $connection->executeStatement($sql);
        }

        $recorder->statements = [];

        return [$connection, $recorder];
    }

    /**
     * The first word of each statement recorded.
     *
     * @return list<string>
     */
    private function verbs(RecordingMiddleware $recorder): array
    {
        return array_map(static fn (string $statement): string => explode(' ', $statement, 2)[0], $recorder->statements);
    }

    public static function connection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $platform = $connection->getDatabasePlatform();

        foreach (AbandonedCartTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }
}
