<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\Exception\ContentTransferBundleExceptionInterface;
use Phil\ContentTransferBundle\Application\Exception\IdentityCollision;
use Phil\ContentTransferBundle\Application\Exception\StoredReceiptUnreadable;
use Phil\ContentTransferBundle\Application\Receipt;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferTables;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalReceiptStore;
use Phil\ContentTransferBundle\Tests\Fixture\PurgesReceipts;
use Phil\ContentTransferBundle\Tests\Fixture\WrittenMeanwhile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalIdentityMap::class)]
#[CoversClass(DbalReceiptStore::class)]
#[CoversClass(StoredReceiptUnreadable::class)]
#[CoversClass(IdentityCollision::class)]
final class DbalStoresTest extends TestCase
{
    use PurgesReceipts;

    private const string ID = '01JD5Z0000000000000000000A';

    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->createTables($this->connection);
    }

    public function testTheIdentityMapRemembersReplacesAndForgetsEachItemOfEachSite(): void
    {
        $map = new DbalIdentityMap($this->connection);
        $page = new ItemRef('page', '42');

        self::assertNull($map->targetOf('site-a.example', $page));

        $map->remember('site-a.example', $page, 'r1');
        $map->remember('site-b.example', $page, 'r2');
        $map->remember('site-a.example', new ItemRef('media', '42'), 'r3');

        self::assertSame('r1', $map->targetOf('site-a.example', $page));
        self::assertSame('r2', $map->targetOf('site-b.example', $page));

        $map->remember('site-a.example', $page, 'r4');

        self::assertSame('r4', $map->targetOf('site-a.example', $page));
        self::assertSame('r3', $map->targetOf('site-a.example', new ItemRef('media', '42')));
        self::assertSame(3, $this->rows(ContentTransferTables::IDENTITIES));

        $map->forget('site-a.example', $page);

        self::assertNull($map->targetOf('site-a.example', $page));
        self::assertSame('r2', $map->targetOf('site-b.example', $page));
    }

    public function testIdentifiersThatDifferByTrailingSpacesAreTwoItems(): void
    {
        $map = new DbalIdentityMap($this->connection);

        $map->remember('site-a.example', new ItemRef('page', '42'), 'r1');
        $map->remember('site-a.example', new ItemRef('page', '42 '), 'r2');

        self::assertSame('r1', $map->targetOf('site-a.example', new ItemRef('page', '42')));
        self::assertSame('r2', $map->targetOf('site-a.example', new ItemRef('page', '42 ')));

        $map->forget('site-a.example', new ItemRef('page', '42 '));

        self::assertSame('r1', $map->targetOf('site-a.example', new ItemRef('page', '42')));
        self::assertNull($map->targetOf('site-a.example', new ItemRef('page', '42 ')));
    }

    public function testATableThatPadsNeverConfusesTwoIdentifiers(): void
    {
        $this->connection->executeStatement('DROP TABLE '.ContentTransferTables::IDENTITIES);
        // The padding of `utf8mb4_bin`, as SQLite's RTRIM compares.
        $this->connection->executeStatement('CREATE TABLE '.ContentTransferTables::IDENTITIES.' (origin VARCHAR(100) NOT NULL, kind VARCHAR(32) NOT NULL, source_id VARCHAR(191) NOT NULL COLLATE RTRIM, target_id VARCHAR(191) NOT NULL, PRIMARY KEY (origin, kind, source_id))');

        $map = new DbalIdentityMap($this->connection);
        $map->remember('site-a.example', new ItemRef('page', '42'), 'r1');
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.ContentTransferTables::IDENTITIES." WHERE source_id = '42 '"), 'the table pads');

        self::assertNull($map->targetOf('site-a.example', new ItemRef('page', '42 ')));

        try {
            $map->remember('site-a.example', new ItemRef('page', '42 '), 'r2');
            self::fail('An identifier was written over another.');
        } catch (IdentityCollision $identityCollision) {
            self::assertSame('The identity map holds another item of "site-a.example" under the key of "page:42 ": its table compares identifiers that differ as equal.', $identityCollision->getMessage());
            self::assertInstanceOf(UniqueConstraintViolationException::class, $identityCollision->getPrevious());
        }

        $map->forget('site-a.example', new ItemRef('page', '42 '));

        self::assertSame('r1', $map->targetOf('site-a.example', new ItemRef('page', '42')));

        $map->remember('site-a.example', new ItemRef('page', '42'), 'r3');
        self::assertSame('r3', $map->targetOf('site-a.example', new ItemRef('page', '42')));

        $map->forget('site-a.example', new ItemRef('page', '42'));
        self::assertSame(0, $this->rows(ContentTransferTables::IDENTITIES));
    }

    public function testARowWrittenMeanwhileIsUpdatedAndTheTransactionLives(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([new WrittenMeanwhile()]));
        $this->createTables($connection);
        $map = new DbalIdentityMap($connection);

        $connection->transactional(static function () use ($map): void {
            $map->remember('site-a.example', new ItemRef('page', '42'), 'r1');
            $map->remember('site-a.example', new ItemRef('page', '43'), 'r2');
        });

        self::assertSame('r1', $map->targetOf('site-a.example', new ItemRef('page', '42')));
        self::assertSame('r2', $map->targetOf('site-a.example', new ItemRef('page', '43')));
    }

    public function testAReceiptComesBackWholeInUtcToTheSecond(): void
    {
        $store = new DbalReceiptStore($this->connection);
        $toronto = new DateTimeZone('America/Toronto');
        $receipt = new Receipt(self::ID, 'site-a.example', 'site-a', str_repeat('a', 64), new DateTimeImmutable('2026-06-01 06:00:00.5', $toronto), new DateTimeImmutable('2026-06-02 04:00:00', $toronto), 12, true);

        $store->add($receipt, '{"package": true}');
        $found = $store->find(self::ID);

        self::assertNotNull($found);
        self::assertSame(self::ID, $found->id);
        self::assertSame('site-a.example', $found->origin);
        self::assertSame('site-a', $found->source);
        self::assertSame(str_repeat('a', 64), $found->sha256);
        self::assertSame('2026-06-01 10:00:00 UTC', $found->exportedAt->format('Y-m-d H:i:s T'));
        self::assertSame('2026-06-02 08:00:00 UTC', $found->receivedAt->format('Y-m-d H:i:s T'));
        self::assertSame(12, $found->items);
        self::assertTrue($found->allowLocalhost);
        self::assertNull($found->importedAt);
        self::assertSame([], $found->counts);
        self::assertSame(0, $found->remainingLinks);
        self::assertSame('{"package": true}', $store->package(self::ID));
        self::assertNull($store->find('01JD5Z0000000000000000000B'));
        self::assertNull($store->package('01JD5Z0000000000000000000B'));
    }

    public function testAnImportIsRecordedAndItsPackageReleasedOnlyWhenAsked(): void
    {
        $store = new DbalReceiptStore($this->connection);
        $receipt = new Receipt(self::ID, 'site-a.example', null, str_repeat('a', 64), new DateTimeImmutable('@0'), new DateTimeImmutable('@0'), 3, false);
        $store->add($receipt, '{}');
        $other = new Receipt('01JD5Z0000000000000000000B', 'site-a.example', null, str_repeat('b', 64), new DateTimeImmutable('@0'), new DateTimeImmutable('@0'), 1, false);
        $store->add($other, '[]');
        $imported = new Receipt(self::ID, 'site-a.example', null, str_repeat('a', 64), new DateTimeImmutable('@0'), new DateTimeImmutable('@0'), 3, false, new DateTimeImmutable('2026-06-02 09:00:00 UTC'), ['create' => 2, 'link' => 1], 4);

        $store->markImported($imported, false);
        $found = $store->find(self::ID);

        self::assertNotNull($found);
        self::assertNull($found->source);
        self::assertFalse($found->allowLocalhost);
        self::assertSame('2026-06-02 09:00:00', $found->importedAt?->format('Y-m-d H:i:s'));
        self::assertSame(['create' => 2, 'link' => 1], $found->counts);
        self::assertSame(4, $found->remainingLinks);
        self::assertSame('{}', $store->package(self::ID));

        $store->markImported($imported, true);

        self::assertNull($store->package(self::ID));
        self::assertNotNull($store->find(self::ID));
        self::assertFalse($store->find($other->id)?->isImported());
        self::assertSame('[]', $store->package($other->id));
    }

    public function testTheMostRecentComeFirstWithinTheLimit(): void
    {
        $store = new DbalReceiptStore($this->connection);

        foreach (['B', 'C', 'A'] as $last) {
            $store->add(new Receipt('01JD5Z000000000000000000'.$last.'0', 'site-a.example', null, str_repeat('a', 64), new DateTimeImmutable('@0'), new DateTimeImmutable('@0'), 1, false), '{}');
        }

        self::assertSame(['01JD5Z000000000000000000C0', '01JD5Z000000000000000000B0'], array_map(static fn (Receipt $receipt): string => $receipt->id, $store->recent(2)));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function unreadable(): iterable
    {
        yield 'a report that is not JSON' => ['report', '{'];
        yield 'a report without counts' => ['report', '{"remaining_links": 0}'];
        yield 'counts that are not a map' => ['report', '{"counts": 3, "remaining_links": 0}'];
        yield 'links left that are not a number' => ['report', '{"counts": {}, "remaining_links": "2"}'];
        yield 'an unknown action' => ['report', '{"counts": {"delete": 1}, "remaining_links": 0}'];
        yield 'a count that is not a number' => ['report', '{"counts": {"create": "x"}, "remaining_links": 0}'];
        yield 'a count after text' => ['report', '{"counts": {"create": "x12"}, "remaining_links": 0}'];
        yield 'a count before text' => ['report', '{"counts": {"create": "12x"}, "remaining_links": 0}'];
        yield 'a count before a line break' => ['report', '{"counts": {"create": "12\\n"}, "remaining_links": 0}'];
        yield 'a report too deep' => ['report', '{"counts": {"create": [[1]]}, "remaining_links": 0}'];
        yield 'items that are not a number' => ['items', 'twelve'];
        yield 'an instant that is not one' => ['received_at', 'not an instant'];
        yield 'no instant of export' => ['exported_at', null];
        yield 'no instant of reception' => ['received_at', null];
        yield 'no origin' => ['origin', null];
    }

    #[DataProvider('unreadable')]
    public function testARowTheBundleNeverWritesIsRefused(string $column, mixed $value): void
    {
        $this->connection->insert(ContentTransferTables::RECEIPTS, ['id' => self::ID, 'origin' => 'site-a.example', 'source' => null, 'sha256' => str_repeat('a', 64), 'exported_at' => '2026-06-01 10:00:00', 'received_at' => '2026-06-01 10:00:00', 'items' => 1, 'allow_localhost' => 0, 'imported_at' => null, 'report' => null, 'package' => '{}']);
        $this->recreateWithoutConstraints();
        $this->connection->update(ContentTransferTables::RECEIPTS, [$column => $value], ['id' => self::ID]);

        try {
            new DbalReceiptStore($this->connection)->find(self::ID);
            self::fail('An unreadable row was read.');
        } catch (StoredReceiptUnreadable $storedReceiptUnreadable) {
            self::assertInstanceOf(ContentTransferBundleExceptionInterface::class, $storedReceiptUnreadable);
            self::assertSame('The stored receipt "'.self::ID.'" is not one the bundle wrote.', $storedReceiptUnreadable->getMessage());
            self::assertNotNull($storedReceiptUnreadable->getPrevious());
        }
    }

    public function testAStoredCountGivenAsTextIsRead(): void
    {
        $this->connection->insert(ContentTransferTables::RECEIPTS, ['id' => self::ID, 'origin' => 'site-a.example', 'source' => null, 'sha256' => str_repeat('a', 64), 'exported_at' => '2026-06-01 10:00:00', 'received_at' => '2026-06-01 10:00:00', 'items' => 1, 'allow_localhost' => 0, 'imported_at' => null, 'report' => '{"counts": {"create": "12"}, "remaining_links": 0}', 'package' => null]);

        self::assertSame(['create' => 12], new DbalReceiptStore($this->connection)->find(self::ID)?->counts);
    }

    #[Override]
    protected function store(): ReceiptStoreInterface
    {
        return new DbalReceiptStore($this->connection);
    }

    private function recreateWithoutConstraints(): void
    {
        // SQLite keeps NOT NULL: the table is copied into one without it, so that a row the bundle never writes exists.
        $this->connection->executeStatement('CREATE TABLE loose AS SELECT * FROM '.ContentTransferTables::RECEIPTS);
        $this->connection->executeStatement('DROP TABLE '.ContentTransferTables::RECEIPTS);
        $this->connection->executeStatement('ALTER TABLE loose RENAME TO '.ContentTransferTables::RECEIPTS);
    }

    private function createTables(Connection $connection): void
    {
        foreach (ContentTransferTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    private function rows(string $table): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM '.$table);

        return is_numeric($count) ? (int) $count : -1;
    }
}
