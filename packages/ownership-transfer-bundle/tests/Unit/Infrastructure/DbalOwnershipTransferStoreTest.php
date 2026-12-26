<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\OwnershipTransfer\Exception\TransferPending;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use Phil\OwnershipTransferBundle\Application\Exception\OwnershipTransferBundleExceptionInterface;
use Phil\OwnershipTransferBundle\Application\Exception\StoredTransferUnreadable;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DbalOwnershipTransferStore::class)]
#[CoversClass(StoredTransferUnreadable::class)]
final class DbalOwnershipTransferStoreTest extends TestCase
{
    private Connection $connection;

    private DbalOwnershipTransferStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (OwnershipTransferTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->store = new DbalOwnershipTransferStore($this->connection);
    }

    public function testATransferComesBackWholeInUtcToTheSecond(): void
    {
        $toronto = new DateTimeZone('America/Toronto');
        $this->store->save(new Transfer(
            $this->id(1),
            new ResourceRef('page', 'é/1'),
            'member-1',
            'member-2',
            'editor',
            Status::Forced,
            new DateTimeImmutable('2026-06-01 08:30:15.75', $toronto),
            new DateTimeImmutable('2026-06-08 08:30:15', $toronto),
            new DateTimeImmutable('2026-06-02 00:00:00.5 UTC'),
            'admin-1',
            "Requested by the group.\nTwice.",
        ));

        $transfer = $this->store->find($this->id(1));

        self::assertNotNull($transfer);
        self::assertSame($this->id(1), $transfer->id);
        self::assertSame('page:é/1', $transfer->resource->key());
        self::assertSame('member-1', $transfer->from);
        self::assertSame('member-2', $transfer->to);
        self::assertSame('editor', $transfer->keptRole);
        self::assertSame(Status::Forced, $transfer->status);
        self::assertSame('2026-06-01 12:30:15.000000 UTC', $transfer->offeredAt->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-06-08 12:30:15 UTC', $transfer->expiresAt?->format('Y-m-d H:i:s T'));
        self::assertSame('2026-06-02 00:00:00.000000 UTC', $transfer->settledAt?->format('Y-m-d H:i:s.u T'));
        self::assertSame('admin-1', $transfer->settledBy);
        self::assertSame("Requested by the group.\nTwice.", $transfer->reason);
        self::assertNull($this->store->find($this->id(2)));
    }

    public function testTheNullsComeBackNull(): void
    {
        $this->store->save(new Transfer($this->id(1), new ResourceRef('group', 'g1'), null, null, null, Status::Forced, $this->at('10:00'), null));

        $transfer = $this->store->find($this->id(1));

        self::assertNotNull($transfer);
        self::assertNull($transfer->from);
        self::assertNull($transfer->to);
        self::assertNull($transfer->keptRole);
        self::assertNull($transfer->expiresAt);
        self::assertNull($transfer->settledAt);
        self::assertNull($transfer->settledBy);
        self::assertNull($transfer->reason);
    }

    public function testASaveReplacesTheTransferWithItsIdentifier(): void
    {
        $offer = $this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00');
        $this->store->save($offer);
        $this->store->save($offer);
        $this->store->save($offer->settled(Status::Declined, $this->at('11:00'), 'member-2'));

        $declined = $this->store->find($this->id(1));

        self::assertNotNull($declined);
        self::assertSame([Status::Declined, 'member-2'], [$declined->status, $declined->settledBy]);
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.OwnershipTransferTables::TRANSFERS));
        self::assertNull($this->store->pendingFor(new ResourceRef('page', 'p1')));
    }

    public function testASecondPendingOfferOnTheResourceIsRefusedEvenUnread(): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00'));
        $this->store->save($this->offer(2, 'page:p2', 'member-1', 'member-2', '10:00'));

        try {
            $this->store->save($this->offer(3, 'page:p1', 'member-1', 'member-3', '10:05'));
            self::fail('A second pending offer was saved.');
        } catch (TransferPending $transferPending) {
            self::assertSame('"page:p1" is already offered to someone.', $transferPending->getMessage());
        }

        self::assertSame($this->id(1), $this->store->pendingFor(new ResourceRef('page', 'p1'))?->id);
        self::assertNull($this->store->find($this->id(3)));
    }

    public function testAnOfferThatEndedLeavesRoomForTheNext(): void
    {
        $first = $this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00');
        $this->store->save($first);
        $this->store->save($first->settled(Status::Cancelled, $this->at('10:01'), 'member-1'));
        $this->store->save($this->offer(2, 'page:p1', 'member-1', 'member-3', '10:02'));

        self::assertSame($this->id(2), $this->store->pendingFor(new ResourceRef('page', 'p1'))?->id);
    }

    public function testTheRefusalKeepsTheApplicationsTransactionAlive(): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00'));

        $this->connection->transactional(function (): void {
            try {
                $this->store->save($this->offer(2, 'page:p1', 'member-1', 'member-3', '10:01'));
            } catch (TransferPending) {
            }

            $this->store->save($this->offer(3, 'page:p3', 'member-1', 'member-3', '10:02'));
        });

        self::assertSame($this->id(3), $this->store->pendingFor(new ResourceRef('page', 'p3'))?->id);
    }

    public function testThePendingOffersOfAMemberInTheOrderTheyWereOffered(): void
    {
        $this->store->save($this->offer(3, 'page:p3', 'member-1', 'member-2', '10:00'));
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00'));
        $this->store->save($this->offer(2, 'page:p2', 'member-3', 'member-2', '09:00'));
        $this->store->save($this->offer(4, 'page:p4', 'member-1', 'member-3', '08:00'));

        $declined = $this->offer(5, 'page:p5', 'member-1', 'member-2', '07:00');
        $this->store->save($declined->settled(Status::Declined, $this->at('07:30'), 'member-2'));

        self::assertSame([$this->id(2), $this->id(1), $this->id(3)], $this->ids($this->store->pendingTo('member-2', 10)));
        self::assertSame([$this->id(2), $this->id(1)], $this->ids($this->store->pendingTo('member-2', 2)));
        self::assertSame([$this->id(4), $this->id(1), $this->id(3)], $this->ids($this->store->pendingFrom('member-1', 10)));
        self::assertSame([$this->id(4)], $this->ids($this->store->pendingFrom('member-1', 1)));
        self::assertSame([], $this->store->pendingTo('member-9', 10));
    }

    public function testTheOffersThatWaitLeaveOutTheExpiredOnesBeforeTheLimit(): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '08:00', '12:00'));
        $this->store->save($this->offer(2, 'page:p2', 'member-1', 'member-2', '10:00', '12:00:01'));
        $this->store->save($this->offer(3, 'page:p3', 'member-1', 'member-2', '09:00', '13:00'));
        $this->store->save($this->offer(4, 'page:p4', 'member-1', 'member-2', '08:00', '13:00')->settled(Status::Declined, $this->at('09:00'), 'member-2'));

        self::assertSame([$this->id(3), $this->id(2)], $this->ids($this->store->waitingTo('member-2', $this->at('12:00'), 10)));
        self::assertSame([$this->id(3)], $this->ids($this->store->waitingTo('member-2', $this->at('12:00'), 1)));
        self::assertSame([], $this->store->waitingTo('member-1', $this->at('12:00'), 10));
        self::assertSame([$this->id(3), $this->id(2)], $this->ids($this->store->waitingFrom('member-1', $this->at('12:00'), 10)));
        self::assertSame([$this->id(3)], $this->ids($this->store->waitingFrom('member-1', $this->at('12:00'), 1)));
        self::assertSame([], $this->store->waitingFrom('member-2', $this->at('12:00'), 10));
    }

    public function testTheExpiredOffersEarliestExpiryFirst(): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00', '12:00'));
        $this->store->save($this->offer(2, 'page:p2', 'member-1', 'member-2', '09:00', '13:00'));
        $this->store->save($this->offer(3, 'page:p3', 'member-1', 'member-2', '08:00', '11:00'));
        $this->store->save($this->offer(4, 'page:p4', 'member-1', 'member-2', '08:00', '11:00')->settled(Status::Cancelled, $this->at('09:00'), 'member-1'));
        $this->store->save($this->offer(5, 'page:p5', 'member-1', 'member-2', '08:00', '14:00'));

        self::assertSame([$this->id(3), $this->id(1), $this->id(2)], $this->ids($this->store->pendingExpiredAt($this->at('13:00'), 10)));
        self::assertSame([$this->id(3)], $this->ids($this->store->pendingExpiredAt($this->at('13:00'), 1)));
        self::assertSame([], $this->store->pendingExpiredAt($this->at('10:59:59'), 10));
    }

    public function testTheHistoryOfAResourcePageByPage(): void
    {
        $this->store->save($this->offer(2, 'page:p1', 'member-1', 'member-2', '10:00')->settled(Status::Declined, $this->at('10:30'), 'member-2'));
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-3', '10:00')->settled(Status::Cancelled, $this->at('10:10'), 'member-1'));
        $this->store->save($this->offer(3, 'page:p1', 'member-1', 'member-4', '11:00'));
        $this->store->save($this->offer(4, 'page:p2', 'member-1', 'member-4', '09:00'));
        $this->store->save($this->offer(5, 'course:p1', 'member-1', 'member-4', '09:00'));

        $page = new ResourceRef('page', 'p1');

        self::assertSame([$this->id(1), $this->id(2), $this->id(3)], $this->ids($this->store->historyOf($page, 10, 0)));
        self::assertSame([$this->id(2)], $this->ids($this->store->historyOf($page, 1, 1)));
        self::assertSame([], $this->store->historyOf($page, 10, 3));
    }

    public function testTheTransfersAMemberGaveReceivedOrSettled(): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00'));
        $this->store->save($this->offer(2, 'page:p2', 'member-2', 'member-3', '09:00'));
        $this->store->save(new Transfer($this->id(3), new ResourceRef('page', 'p3'), 'member-4', 'member-5', null, Status::Forced, $this->at('08:00'), null, $this->at('08:00'), 'member-2', 'Asked.'));
        $this->store->save($this->offer(4, 'page:p4', 'member-4', 'member-5', '07:00'));

        self::assertSame([$this->id(3), $this->id(2), $this->id(1)], $this->ids($this->store->involving('member-2')));
        self::assertSame([], $this->store->involving('member-9'));
    }

    public function testForgettingAResourceRemovesItsTransfersOnly(): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00'));
        $this->store->save($this->offer(2, 'page:p2', 'member-1', 'member-2', '10:00'));
        $this->store->save($this->offer(3, 'course:p1', 'member-1', 'member-2', '10:00'));

        $this->store->forgetResource(new ResourceRef('page', 'p1'));

        self::assertNull($this->store->find($this->id(1)));
        self::assertNotNull($this->store->find($this->id(2)));
        self::assertNotNull($this->store->find($this->id(3)));
    }

    public function testForgettingAMemberTakesTheirNameOffEveryTransfer(): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00'));
        $this->store->save($this->offer(2, 'page:p2', 'member-2', 'member-1', '10:00'));
        $this->store->save(new Transfer($this->id(3), new ResourceRef('page', 'p3'), 'member-3', 'member-4', 'viewer', Status::Forced, $this->at('08:00'), null, $this->at('08:00'), 'member-1', 'Asked.'));

        $this->store->forgetMember('member-1');

        self::assertSame([null, 'member-2'], [$this->store->find($this->id(1))?->from, $this->store->find($this->id(1))?->to]);
        self::assertSame(['member-2', null], [$this->store->find($this->id(2))?->from, $this->store->find($this->id(2))?->to]);
        $forced = $this->store->find($this->id(3));
        self::assertNotNull($forced);
        self::assertSame(['member-3', 'member-4', null, 'viewer', 'Asked.'], [$forced->from, $forced->to, $forced->settledBy, $forced->keptRole, $forced->reason]);
        self::assertSame([], $this->store->involving('member-1'));
    }

    public function testTheLibraryRunsOnTheStore(): void
    {
        $clock = new MockClock('2026-06-01 10:00:00 UTC');
        $owners = new InMemoryOwnerRegistry();
        $transfers = new OwnershipTransfers($this->store, $owners, $clock, lifetime: 'PT1H');
        $page = new ResourceRef('page', 'p1');
        $course = new ResourceRef('course', 'c1');
        $owners->own($page, 'member-1');
        $owners->own($course, 'member-1');

        $offer = $transfers->offer($page, 'member-1', 'member-2', 'editor');
        $transfers->offer($course, 'member-1', 'member-3');

        self::assertSame([$offer->id], $this->ids($transfers->offersTo('member-2')));

        $transfers->accept($offer->id, 'member-2');
        $clock->modify('+2 hours');

        self::assertSame('member-2', $owners->ownerOf($page));
        self::assertSame('editor', $owners->roleOf($page, 'member-1'));
        self::assertSame(1, $transfers->expire());
        self::assertSame([Status::Expired], array_map(static fn (Transfer $transfer): Status => $transfer->status, $transfers->historyOf($course)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadableRows(): iterable
    {
        yield 'an unknown status' => ['status', "'lost'"];
        yield 'a malformed type' => ['resource_type', "'Page'"];
        yield 'a malformed instant' => ['offered_at', "'yesterday at noon'"];
    }

    #[DataProvider('unreadableRows')]
    public function testARowTheBundleNeverWritesIsRefused(string $column, string $value): void
    {
        $this->store->save($this->offer(1, 'page:p1', 'member-1', 'member-2', '10:00'));
        $this->connection->executeStatement('UPDATE '.OwnershipTransferTables::TRANSFERS.' SET '.$column.' = '.$value);

        try {
            $this->store->find($this->id(1));
            self::fail('The row was read.');
        } catch (StoredTransferUnreadable $storedTransferUnreadable) {
            self::assertInstanceOf(OwnershipTransferBundleExceptionInterface::class, $storedTransferUnreadable);
            self::assertSame('The stored transfer "'.$this->id(1).'" is not one the bundle wrote.', $storedTransferUnreadable->getMessage());
            self::assertNotNull($storedTransferUnreadable->getPrevious());
            self::assertSame(0, $storedTransferUnreadable->getCode());
        }
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function incompleteRows(): iterable
    {
        yield 'no instant of offer' => [['status' => 'forced']];
        yield 'no status' => [['offered_at' => '2026-06-01 10:00:00']];
    }

    /**
     * @param array<string, string> $columns
     */
    #[DataProvider('incompleteRows')]
    public function testARowMissingWhatTheBundleAlwaysWritesIsRefused(array $columns): void
    {
        // A table without the constraints the bundle declares, as a hand-made one may be.
        $this->connection->executeStatement('DROP TABLE '.OwnershipTransferTables::TRANSFERS);
        $this->connection->executeStatement('CREATE TABLE '.OwnershipTransferTables::TRANSFERS.' (id VARCHAR(26), resource_type VARCHAR(32), resource_id VARCHAR(191), from_member VARCHAR(191), to_member VARCHAR(191), kept_role VARCHAR(32), status VARCHAR(16), offered_at VARCHAR(32), expires_at VARCHAR(32), settled_at VARCHAR(32), settled_by VARCHAR(191), reason TEXT, pending_resource VARCHAR(224))');
        $this->connection->insert(OwnershipTransferTables::TRANSFERS, ['id' => $this->id(1), 'resource_type' => 'page', 'resource_id' => 'p1', ...$columns]);

        $this->expectException(StoredTransferUnreadable::class);

        $this->store->find($this->id(1));
    }

    private function offer(int $id, string $resource, string $from, string $to, string $at, string $expires = '23:00'): Transfer
    {
        return new Transfer($this->id($id), ResourceRef::fromKey($resource), $from, $to, null, Status::Pending, $this->at($at), $this->at($expires));
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-06-01 '.$time, new DateTimeZone('UTC'));
    }

    /**
     * A ULID whose order follows the number.
     */
    private function id(int $number): string
    {
        return '01JD5Z00000000000000000'.str_pad((string) $number, 3, '0', \STR_PAD_LEFT);
    }

    /**
     * @param list<Transfer> $transfers
     *
     * @return list<string>
     */
    private function ids(array $transfers): array
    {
        return array_map(static fn (Transfer $transfer): string => $transfer->id, $transfers);
    }
}
