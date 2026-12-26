<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Unit;

use DateTimeImmutable;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryOwnershipTransferStore::class)]
#[CoversClass(InMemoryOwnerRegistry::class)]
final class InMemoryTest extends TestCase
{
    private InMemoryOwnershipTransferStore $store;

    private ResourceRef $group;

    private ResourceRef $page;

    protected function setUp(): void
    {
        $this->store = new InMemoryOwnershipTransferStore();
        $this->group = new ResourceRef('group', 'g1');
        $this->page = new ResourceRef('page', 'p1');
    }

    public function testTheStoreFindsWhatItSaved(): void
    {
        $transfer = $this->transfer(1, $this->group, 'ana', 'bob');
        $this->store->save($transfer);

        self::assertSame($transfer, $this->store->find($transfer->id));
        self::assertNull($this->store->find($this->transfer(2, $this->group, 'ana', 'bob')->id));

        $declined = $transfer->settled(Status::Declined, new DateTimeImmutable('2026-12-06'), 'bob');
        $this->store->save($declined);
        self::assertSame($declined, $this->store->find($transfer->id));
        self::assertSame([$declined], $this->store->historyOf($this->group, 10, 0));
    }

    public function testThePendingTransferOfAResourceIsFound(): void
    {
        $declined = $this->transfer(1, $this->group, 'ana', 'bob')->settled(Status::Declined, new DateTimeImmutable('2026-12-06'), 'bob');
        $other = $this->transfer(2, $this->page, 'ana', 'bob');
        $pending = $this->transfer(3, $this->group, 'ana', 'cleo');
        $this->store->save($declined);
        $this->store->save($other);

        self::assertNull($this->store->pendingFor($this->group));

        $this->store->save($pending);

        self::assertSame($pending, $this->store->pendingFor($this->group));
    }

    public function testPendingTransfersAreReadByRecipientAndByMaker(): void
    {
        $first = $this->transfer(1, $this->group, 'ana', 'bob');
        $second = $this->transfer(2, $this->page, 'cleo', 'bob');
        $declined = $this->transfer(3, new ResourceRef('page', 'p2'), 'ana', 'bob')->settled(Status::Declined, new DateTimeImmutable('2026-12-06'), 'bob');
        $this->store->save($first);
        $this->store->save($second);
        $this->store->save($declined);

        self::assertSame([$first, $second], $this->store->pendingTo('bob', 10));
        self::assertSame([$first], $this->store->pendingTo('bob', 1));
        self::assertSame([], $this->store->pendingTo('ana', 10));
        self::assertSame([$first], $this->store->pendingFrom('ana', 10));
        self::assertSame([$second], $this->store->pendingFrom('cleo', 1));
    }

    public function testWaitingTransfersAreThosePendingAndNotExpired(): void
    {
        $now = new DateTimeImmutable('2026-12-10 10:00:00');
        $this->store->save($this->transfer(1, $this->group, 'ana', 'bob', '2026-12-10 10:00:00'));
        $this->store->save($this->transfer(2, new ResourceRef('page', 'p2'), 'ana', 'bob', '2026-12-11 10:00:00')->settled(Status::Declined, $now, 'bob'));

        $first = $this->transfer(3, $this->page, 'ana', 'bob', '2026-12-10 10:00:01');
        $second = $this->transfer(4, new ResourceRef('page', 'p3'), 'ana', 'bob', '2026-12-11 10:00:00');
        $this->store->save($first);
        $this->store->save($second);

        self::assertSame([$first, $second], $this->store->waitingTo('bob', $now, 10));
        self::assertSame([$first], $this->store->waitingTo('bob', $now, 1));
        self::assertSame([], $this->store->waitingTo('ana', $now, 10));
        self::assertSame([$first, $second], $this->store->waitingFrom('ana', $now, 10));
        self::assertSame([$first], $this->store->waitingFrom('ana', $now, 1));
        self::assertSame([], $this->store->waitingFrom('bob', $now, 10));
    }

    public function testExpiredPendingTransfersComeEarliestFirst(): void
    {
        $late = $this->transfer(1, $this->group, 'ana', 'bob', '2026-12-10 10:00:00');
        $early = $this->transfer(2, $this->page, 'ana', 'bob', '2026-12-08 10:00:00');
        $future = $this->transfer(3, new ResourceRef('page', 'p2'), 'ana', 'bob', '2026-12-20 10:00:00');
        $ended = $this->transfer(4, new ResourceRef('page', 'p3'), 'ana', 'bob', '2026-12-07 10:00:00')->settled(Status::Cancelled, new DateTimeImmutable('2026-12-06'), 'ana');
        foreach ([$late, $early, $future, $ended] as $transfer) {
            $this->store->save($transfer);
        }

        $now = new DateTimeImmutable('2026-12-10 10:00:00');

        self::assertSame([$early, $late], $this->store->pendingExpiredAt($now, 10));
        self::assertSame([$early], $this->store->pendingExpiredAt($now, 1));
        self::assertSame([], $this->store->pendingExpiredAt(new DateTimeImmutable('2026-12-08 09:59:59'), 10));
    }

    public function testTheHistoryIsInTheOrderOfOffers(): void
    {
        $first = $this->transfer(1, $this->group, 'ana', 'bob');
        $other = $this->transfer(2, $this->page, 'ana', 'bob');
        $second = $this->transfer(3, $this->group, 'bob', 'cleo');
        $this->store->save($first);
        $this->store->save($other);
        $this->store->save($second);

        self::assertSame([$first, $second], $this->store->historyOf($this->group, 10, 0));
        self::assertSame([$second], $this->store->historyOf($this->group, 10, 1));
        self::assertSame([$first], $this->store->historyOf($this->group, 1, 0));
    }

    public function testTransfersInvolvingAMemberAreFound(): void
    {
        $first = $this->transfer(1, $this->group, 'ana', 'bob');
        $second = $this->transfer(2, $this->page, 'cleo', 'dan')->settled(Status::Cancelled, new DateTimeImmutable('2026-12-06'), 'bob');
        $third = $this->transfer(3, new ResourceRef('page', 'p2'), 'cleo', 'dan');
        $this->store->save($first);
        $this->store->save($second);
        $this->store->save($third);

        self::assertSame([$first, $second], $this->store->involving('bob'));
    }

    public function testForgettingAResourceRemovesOnlyItsTransfers(): void
    {
        $first = $this->transfer(1, $this->group, 'ana', 'bob');
        $other = $this->transfer(2, $this->page, 'ana', 'bob');
        $this->store->save($first);
        $this->store->save($other);

        $this->store->forgetResource($this->group);

        self::assertNull($this->store->find($first->id));
        self::assertSame($other, $this->store->find($other->id));
    }

    public function testForgettingAMemberTakesItsNameOff(): void
    {
        $first = $this->transfer(1, $this->group, 'ana', 'bob');
        $other = $this->transfer(2, $this->page, 'cleo', 'dan');
        $this->store->save($first);
        $this->store->save($other);

        $this->store->forgetMember('bob');

        self::assertEquals($first->withoutMember('bob'), $this->store->find($first->id));
        self::assertEquals($other, $this->store->find($other->id));
        self::assertSame([], $this->store->involving('bob'));
    }

    public function testTheRegistryMovesAResourceAndKeepsTheFormerOwnersRole(): void
    {
        $registry = new InMemoryOwnerRegistry();

        self::assertNull($registry->ownerOf($this->group));

        $registry->own($this->group, 'ana');
        $registry->own($this->page, 'cleo');
        self::assertSame('ana', $registry->ownerOf($this->group));

        $registry->transfer($this->group, 'ana', 'bob', 'editor');
        self::assertSame('bob', $registry->ownerOf($this->group));
        self::assertSame('editor', $registry->roleOf($this->group, 'ana'));
        self::assertNull($registry->roleOf($this->page, 'ana'));
        self::assertSame('cleo', $registry->ownerOf($this->page));

        // Back to the former owner, who becomes the owner again and keeps no role beside it.
        $registry->transfer($this->group, 'bob', 'ana', null);
        self::assertSame('ana', $registry->ownerOf($this->group));
        self::assertNull($registry->roleOf($this->group, 'ana'));
        self::assertNull($registry->roleOf($this->group, 'bob'));

        $registry->transfer($this->page, null, 'dan', 'viewer');
        self::assertSame('dan', $registry->ownerOf($this->page));
        self::assertNull($registry->roleOf($this->page, 'dan'));
    }

    private function transfer(int $n, ResourceRef $resource, string $from, string $to, string $expiresAt = '2026-12-12 10:00:00'): Transfer
    {
        return new Transfer(\sprintf('01JE%022d', $n), $resource, $from, $to, null, Status::Pending, new DateTimeImmutable('2026-12-05 10:00:00'), new DateTimeImmutable($expiresAt));
    }
}
