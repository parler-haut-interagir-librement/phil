<?php

declare(strict_types=1);

namespace Phil\EditLockBundle\Tests\Unit\Application;

use Phil\EditLockBundle\Application\BlockSaves;
use Phil\EditLockBundle\Application\EditLocks;
use Phil\EditLockBundle\Application\Exception\EditRefused;
use Phil\EditLockBundle\Application\Exception\InvalidBlock;
use Phil\EditLockBundle\Application\Exception\LeaseHeld;
use Phil\EditLockBundle\Application\Exception\LeaseLost;
use Phil\EditLockBundle\Domain\Exception\InvalidLease;
use Phil\EditLockBundle\Domain\ValueObject\Holder;
use Phil\EditLockBundle\Domain\ValueObject\LeaseKey;
use Phil\EditLockBundle\Infrastructure\Memory\InMemoryLeaseRepository;
use Phil\EditLockBundle\Tests\Unit\Fixture\Policy;
use Phil\EditLockBundle\Tests\Unit\Fixture\RacingRepository;
use Phil\EditLockBundle\Tests\Unit\Fixture\RecordingBlockStore;
use Phil\EditLockBundle\Tests\Unit\Fixture\RecordingBroadcaster;
use Phil\Ujo\Block;
use Phil\Ujo\Exception\UjoException;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Type\BlockTypeRegistry;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(BlockSaves::class)]
#[CoversClass(InvalidBlock::class)]
#[CoversClass(EditLocks::class)]
final class BlockSavesTest extends TestCase
{
    private InMemoryLeaseRepository $leases;

    private EditLocks $locks;

    private RecordingBroadcaster $told;

    private RecordingBlockStore $kept;

    private BlockSaves $blocks;

    private Holder $bob;

    protected function setUp(): void
    {
        $this->told = new RecordingBroadcaster();
        $this->kept = new RecordingBlockStore();
        $this->leases = new InMemoryLeaseRepository();
        $this->locks = new EditLocks($this->leases, new MockClock('2026-11-06 10:00:00 UTC'), 30, new Policy());
        $this->blocks = new BlockSaves($this->locks, $this->told, new Ujo(), $this->kept);
        $this->bob = Holder::of('bob', 'Bob');
    }

    public function testTheHolderOfABlockSavesIt(): void
    {
        $this->locks->acquire(LeaseKey::of('page', 'b1'), $this->bob);
        $block = $this->blocks->save('page', $this->bob, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => '<strong>Hi</strong>']], 'root', 'b0');

        self::assertSame(['b1', 'paragraph', ['text' => '<strong>Hi</strong>']], [$block->id, $block->type, $block->data]);
        self::assertSame(['save page b1 paragraph root b0 bob #2'], $this->kept->kept, 'The acquisition was the first claim on the page, the save the second.');
        $first = $this->told->told;

        $this->blocks->save('page', $this->bob, ['id' => 'b1', 'type' => 'header', 'data' => ['text' => 'T', 'level' => 2]]);
        $this->blocks->save('page', $this->bob, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']], 't9:12');
        $this->blocks->save('page', $this->bob, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']], 't9');
        $this->blocks->remove('page', $this->bob, 'b1');

        self::assertSame([
            'save page b1 paragraph root b0 bob #2',
            'save page b1 header root - bob #3',
            'save page b1 paragraph t9:12 - bob #4',
            'save page b1 paragraph t9 - bob #5',
            'remove page b1 bob #6',
        ], $this->kept->kept);
        self::assertSame(['saved page by bob in root after b0 {"blocks":[{"id":"b1","type":"paragraph","data":{"text":"<strong>Hi</strong>"}}]}'], $first);
        self::assertSame([
            'saved page by bob in root after - {"blocks":[{"id":"b1","type":"header","data":{"text":"T","level":2}}]}',
            'saved page by bob in t9:12 after - {"blocks":[{"id":"b1","type":"paragraph","data":{"text":"x"}}]}',
            'saved page by bob in t9 after - {"blocks":[{"id":"b1","type":"paragraph","data":{"text":"x"}}]}',
            'removed page by bob b1',
        ], \array_slice($this->told->told, 1));
    }

    public function testTheWholeResourceCoversEveryBlock(): void
    {
        $this->locks->acquire(LeaseKey::of('page'), $this->bob);
        $blocks = new BlockSaves($this->locks, $this->told);

        self::assertSame('any', $blocks->save('page', $this->bob, ['id' => 'any', 'type' => 'paragraph', 'data' => ['text' => 'x']])->id);
        $blocks->remove('page', $this->bob, 'other');
        self::assertSame(['removed page by bob other'], \array_slice($this->told->told, 1));
    }

    public function testOnlyTheHolderSaves(): void
    {
        $this->locks->acquire(LeaseKey::of('page', 'b1'), Holder::of('cy', 'Cy'));

        foreach ([
            function (): void {
                $this->blocks->save('page', $this->bob, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']]);
            },
            function (): void {
                $this->blocks->save('page', $this->bob, ['id' => 'b2', 'type' => 'paragraph', 'data' => ['text' => 'x']]);
            },
            function (): void {
                $this->blocks->remove('page', $this->bob, 'b1');
            },
        ] as $write) {
            try {
                $write();
                self::fail('A block was written without its lease.');
            } catch (LeaseLost) {
            }
        }

        self::assertSame([[], []], [$this->kept->kept, $this->told->told]);

        try {
            $this->blocks->remove('page', $this->bob, 'not an id');
            self::fail('A block without an identifier.');
        } catch (InvalidLease) {
        }
    }

    public function testAContainerIsNotSavedOverABlockAnotherHolderHoldsInIt(): void
    {
        $cy = Holder::of('cy', 'Cy');
        $this->locks->acquire(LeaseKey::of('page', 't1'), $this->bob);
        $this->locks->acquire(LeaseKey::of('page', 'c0'), $cy);

        $toggle = ['id' => 't1', 'type' => 'toggle', 'data' => ['text' => 'T', 'blocks' => [
            ['id' => 'c0', 'type' => 'paragraph', 'data' => ['text' => 'first']],
            ['id' => 'c1', 'type' => 'columns', 'data' => ['cols' => [['blocks' => [['id' => 'c2', 'type' => 'paragraph', 'data' => ['text' => 'deep']]]]]]],
        ]]];
        $told = \count($this->told->told);

        try {
            $this->blocks->save('page', $this->bob, $toggle);
            self::fail('A container was saved over a block another holder holds in it.');
        } catch (LeaseHeld $leaseHeld) {
            self::assertSame('page#c0', $leaseHeld->lease?->key()->toString());
            self::assertSame('"page#c0" is held by "Cy".', $leaseHeld->getMessage());
        }

        $this->locks->release(LeaseKey::of('page', 'c0'), $cy);
        $this->locks->acquire(LeaseKey::of('page', 'c2'), $cy);

        try {
            $this->blocks->save('page', $this->bob, $toggle);
            self::fail('A container was saved over a block another holder holds deeper in it.');
        } catch (LeaseHeld $leaseHeld) {
            self::assertSame('page#c2', $leaseHeld->lease?->key()->toString());
        }

        self::assertSame([], $this->kept->kept);
        self::assertCount($told, $this->told->told);

        $this->locks->release(LeaseKey::of('page', 'c2'), $cy);
        $this->locks->acquire(LeaseKey::of('page', 'c1'), $this->bob);
        $this->locks->acquire(LeaseKey::of('page', 'other'), $cy);

        $this->blocks->save('page', $this->bob, $toggle);

        self::assertSame(['save page t1 toggle root - bob #8'], $this->kept->kept, 'Blocks the holder holds, or outside the container, do not stop it.');
        self::assertSame(['page t1', 'page t1', 'page t1'], $this->kept->asked);
    }

    public function testTheBlocksTheStoreKeepsInABlockAreNotReplacedOrRemovedUnderAnotherHoldersLease(): void
    {
        $cy = Holder::of('cy', 'Cy');
        $this->kept->tree = ['t1' => ['c1', 'c2']];
        $this->locks->acquire(LeaseKey::of('page', 't1'), $this->bob);
        $this->locks->acquire(LeaseKey::of('page', 'c2'), $cy);

        $told = \count($this->told->told);

        foreach ([
            fn (): Block => $this->blocks->save('page', $this->bob, ['id' => 't1', 'type' => 'paragraph', 'data' => ['text' => 'no more children']]),
            fn (): Block => $this->blocks->save('page', $this->bob, ['id' => 't1', 'type' => 'toggle', 'data' => ['text' => 'T', 'blocks' => []]]),
            fn () => $this->blocks->remove('page', $this->bob, 't1'),
        ] as $write) {
            try {
                $write();
                self::fail('A block another holder holds was replaced or removed with the block holding it.');
            } catch (LeaseHeld $leaseHeld) {
                self::assertSame('page#c2', $leaseHeld->lease?->key()->toString());
            }
        }

        self::assertSame([], $this->kept->kept);
        self::assertCount($told, $this->told->told);
        self::assertSame(['page t1', 'page t1', 'page t1'], $this->kept->asked);

        $this->locks->release(LeaseKey::of('page', 'c2'), $cy);
        $this->blocks->remove('page', $this->bob, 't1');

        self::assertSame(['remove page t1 bob #6'], $this->kept->kept);
    }

    public function testAnExpiredLeaseInsideABlockDoesNotStopItsHolder(): void
    {
        $clock = new MockClock('2026-11-06 10:00:00 UTC');
        $locks = new EditLocks($this->leases, $clock, 30, new Policy());
        $blocks = new BlockSaves($locks, $this->told, new Ujo(), $this->kept);
        $this->kept->tree = ['t1' => ['c1']];
        $locks->acquire(LeaseKey::of('page', 'c1'), Holder::of('cy', 'Cy'));
        $clock->sleep(31);
        $locks->acquire(LeaseKey::of('page', 't1'), $this->bob);
        $blocks->remove('page', $this->bob, 't1');

        self::assertSame(['remove page t1 bob #3'], $this->kept->kept);
    }

    public function testAHolderNoLongerAllowedToEditWritesNothing(): void
    {
        $this->locks->acquire(LeaseKey::of('page'), $this->bob);
        $revoked = new BlockSaves(new EditLocks($this->leases, new MockClock('2026-11-06 10:00:05 UTC'), 30, new Policy(['ada', 'cy'])), $this->told, new Ujo(), $this->kept);

        foreach ([
            static function () use ($revoked): void {
                $revoked->save('page', Holder::of('bob', 'Bob'), ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']]);
            },
            static function () use ($revoked): void {
                $revoked->remove('page', Holder::of('bob', 'Bob'), 'b1');
            },
        ] as $write) {
            try {
                $write();
                self::fail('A holder the policy refuses wrote a block.');
            } catch (EditRefused $editRefused) {
                self::assertSame('Editing "page" is not allowed.', $editRefused->getMessage());
            }
        }

        self::assertSame([[], []], [$this->kept->kept, $this->told->told]);
    }

    public function testALeaseTakenOverBeforeTheClaimOfASaveOrARemovalWritesNothing(): void
    {
        $clock = new MockClock('2026-11-06 10:00:00 UTC');
        $locks = new EditLocks($this->leases, $clock, 30, new Policy());
        $blocks = new BlockSaves($locks, $this->told, new Ujo(), $this->kept);
        $locks->acquire(LeaseKey::of('page', 'b1'), $this->bob);
        $clock->sleep(31);
        $locks->acquire(LeaseKey::of('page', 'b1'), Holder::of('cy', 'Cy'));
        $told = \count($this->told->told);

        foreach ([
            static fn (): Block => $blocks->save('page', Holder::of('bob', 'Bob'), ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'late']]),
            static fn () => $blocks->remove('page', Holder::of('bob', 'Bob'), 'b1'),
        ] as $write) {
            try {
                $write();
                self::fail('A lease taken over let a late write through.');
            } catch (LeaseLost $leaseLost) {
                self::assertSame('"page#b1" is no longer held.', $leaseLost->getMessage());
            }
        }

        self::assertSame([], $this->kept->kept);
        self::assertCount($told, $this->told->told);
    }

    public function testTheLeaseIsCheckedAndTheBlockWrittenWithinOneClaim(): void
    {
        $racing = new RacingRepository(0, $this->leases);
        $locks = new EditLocks($racing, new MockClock('2026-11-06 10:00:00 UTC'), 30, new Policy());
        $locks->acquire(LeaseKey::of('page', 'b1'), $this->bob);

        $claims = $racing->claims;
        $this->kept->during = static function () use ($racing, $claims): void {
            self::assertSame($claims + 1, $racing->claims, 'The write runs in the claim that checked the lease.');
        };

        new BlockSaves($locks, $this->told, new Ujo(), $this->kept)->save('page', $this->bob, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']]);

        self::assertSame($claims + 1, $racing->claims);
        self::assertSame(['page#b1', 'bob'], [$this->kept->fences[0]->key->toString(), $this->kept->fences[0]->holder->id]);
    }

    public function testASaveOrARemovalTheStoreCouldNotClaimWritesNothing(): void
    {
        $racing = new RacingRepository(0, $this->leases);
        $locks = new EditLocks($racing, new MockClock('2026-11-06 10:00:00 UTC'), 30, new Policy());
        $locks->acquire(LeaseKey::of('page', 'b1'), $this->bob);

        $blocks = new BlockSaves($locks, $this->told, new Ujo(), $this->kept);
        $told = \count($this->told->told);

        foreach ([
            static fn (): Block => $blocks->save('page', Holder::of('bob', 'Bob'), ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']]),
            static fn () => $blocks->remove('page', Holder::of('bob', 'Bob'), 'b1'),
        ] as $write) {
            $racing->timeouts = 1;

            try {
                $write();
                self::fail('A write the store gave up was told.');
            } catch (LeaseHeld $leaseHeld) {
                self::assertNull($leaseHeld->lease);
                self::assertSame('"page#b1" kept changing hands; try again.', $leaseHeld->getMessage());
            }
        }

        self::assertSame([], $this->kept->kept);
        self::assertCount($told, $this->told->told);
    }

    public function testEachWriteHasANewerFenceThanTheOneBefore(): void
    {
        $this->locks->acquire(LeaseKey::of('page'), $this->bob);
        $this->blocks->save('page', $this->bob, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']]);
        $this->locks->heartbeat(LeaseKey::of('page'), $this->bob);
        $this->blocks->remove('page', $this->bob, 'b2');

        [$first, $second] = $this->kept->fences;
        self::assertTrue($second->isNewerThan($first));
        self::assertFalse($first->isNewerThan($second));
        self::assertFalse($first->isNewerThan($first));
        self::assertSame([2, 4], [$first->number, $second->number]);
    }

    public function testABadBlockIsRefused(): void
    {
        $this->locks->acquire(LeaseKey::of('page'), $this->bob);
        $strict = new BlockSaves($this->locks, $this->told, new Ujo(new Normalizer(BlockTypeRegistry::default()->without('header'))));

        foreach ([
            [$this->blocks, 'nope', 'root', null, 'The block is refused: The UJO document is invalid at blocks[0]: a block must be an object.'],
            [$this->blocks, ['id' => 'b1', 'type' => 'paragraph'], 'root', null, 'The block is refused: '],
            [$this->blocks, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 1]], 'root', null, 'The block is refused: '],
            [$strict, ['id' => 'b1', 'type' => 'header', 'data' => ['text' => 'T', 'level' => 2]], 'root', null, 'The block is refused: '],
            [$this->blocks, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']], 'a:b', null, 'The list'],
            [$this->blocks, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']], 'b1:1234', null, 'The list'],
            [$this->blocks, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']], 'b 1', null, 'The list'],
            [$this->blocks, ['id' => 'b1', 'type' => 'paragraph', 'data' => ['text' => 'x']], 'root', 'b 0', 'The block before'],
        ] as [$blocks, $block, $list, $after, $message]) {
            try {
                $blocks->save('page', $this->bob, $block, $list, $after);
                self::fail($message);
            } catch (InvalidBlock $invalidBlock) {
                self::assertStringStartsWith($message, $invalidBlock->getMessage());
                self::assertSame(0, $invalidBlock->getCode());
                self::assertSame(str_starts_with($message, 'The block is refused: '), $invalidBlock->getPrevious() instanceof UjoException);
            }
        }

        self::assertSame([], $this->told->told);
    }
}
