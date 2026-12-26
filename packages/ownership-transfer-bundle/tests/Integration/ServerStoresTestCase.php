<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\OwnershipTransfer\Exception\TransferPending;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The store on a real server read from the environment: instants in UTC to the second, one pending offer per resource
 * kept by the unique index even inside the application's transaction, identifiers that differ by case or accent kept
 * apart, and the library's whole round of offer, acceptance, expiry and forgetting.
 */
abstract class ServerStoresTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testATransferComesBackWholeInUtcToTheSecond(): void
    {
        $store = $this->store();
        $store->save(new Transfer('01JD5Z0000000000000000000A', new ResourceRef('page', 'é-1'), 'member-1', 'member-2', 'editor', Status::Pending, new DateTimeImmutable('2026-06-01 08:30:15.75', new DateTimeZone('America/Toronto')), new DateTimeImmutable('2026-06-08 12:30:15 UTC')));

        $transfer = $store->find('01JD5Z0000000000000000000A');

        self::assertNotNull($transfer);
        self::assertSame('page:é-1', $transfer->resource->key());
        self::assertSame('2026-06-01 12:30:15.000000 UTC', $transfer->offeredAt->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-06-08 12:30:15 UTC', $transfer->expiresAt?->format('Y-m-d H:i:s T'));
        self::assertSame('01JD5Z0000000000000000000A', $store->pendingFor(new ResourceRef('page', 'é-1'))?->id);
    }

    public function testTheSecondPendingOfferIsRefusedAndTheTransactionLives(): void
    {
        $store = $this->store();
        $store->save($this->offer('01JD5Z0000000000000000000A', 'p1', 'member-2'));

        $this->connection()->transactional(function () use ($store): void {
            try {
                $store->save($this->offer('01JD5Z0000000000000000000B', 'p1', 'member-3'));
                self::fail('A second pending offer was saved.');
            } catch (TransferPending) {
            }

            $store->save($this->offer('01JD5Z0000000000000000000C', 'p2', 'member-3'));
        });

        self::assertSame('member-2', $store->pendingFor(new ResourceRef('page', 'p1'))?->to);
        self::assertSame('member-3', $store->pendingFor(new ResourceRef('page', 'p2'))?->to);
        self::assertNull($store->find('01JD5Z0000000000000000000B'));
    }

    public function testIdentifiersThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $store = $this->store();
        $store->save($this->offer('01JD5Z0000000000000000000A', 'page-é', 'member-é'));
        $store->save($this->offer('01JD5Z0000000000000000000B', 'page-e', 'member-e'));
        $store->save($this->offer('01JD5Z0000000000000000000C', 'Page-E', 'Member-E'));

        self::assertSame('member-é', $store->pendingFor(new ResourceRef('page', 'page-é'))?->to);
        self::assertSame('member-e', $store->pendingFor(new ResourceRef('page', 'page-e'))?->to);
        self::assertSame('Member-E', $store->pendingFor(new ResourceRef('page', 'Page-E'))?->to);
        self::assertCount(1, $store->pendingTo('member-e', 10));
        self::assertCount(1, $store->waitingTo('member-e', new DateTimeImmutable('2026-06-08 09:59:59.9 UTC'), 10));
        self::assertSame([], $store->waitingTo('member-e', new DateTimeImmutable('2026-06-08 10:00:00.5 UTC'), 10));
    }

    public function testTheLibrarysWholeRound(): void
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $owners = new InMemoryOwnerRegistry();
        $transfers = new OwnershipTransfers($this->store(), $owners, $clock, lifetime: 'PT1H');
        $page = new ResourceRef('page', 'p1');
        $course = new ResourceRef('course', 'c1');
        $owners->own($page, 'member-1');
        $owners->own($course, 'member-1');

        $offer = $transfers->offer($page, 'member-1', 'member-2', 'viewer');
        $transfers->offer($course, 'member-1', 'member-3');
        $transfers->accept($offer->id, 'member-2');

        $clock->modify('+2 hours');

        self::assertSame(1, $transfers->expire());
        self::assertSame('member-2', $owners->ownerOf($page));
        self::assertCount(2, $transfers->exportOf('member-1'));

        $transfers->forgetMember('member-1');

        self::assertSame([], $transfers->exportOf('member-1'));
        self::assertSame([Status::Accepted], array_map(static fn (Transfer $transfer): Status => $transfer->status, $transfers->historyOf($page)));

        $transfers->forgetResource($page);

        self::assertSame([], $transfers->historyOf($page));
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
        $connection->executeStatement('DROP TABLE IF EXISTS '.OwnershipTransferTables::TRANSFERS);
        $manager = $connection->createSchemaManager();

        foreach (OwnershipTransferTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }

    private function store(): DbalOwnershipTransferStore
    {
        return new DbalOwnershipTransferStore($this->connection());
    }

    private function offer(string $id, string $page, string $to): Transfer
    {
        return new Transfer($id, new ResourceRef('page', $page), 'member-1', $to, null, Status::Pending, new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-08 10:00:00 UTC'));
    }
}
