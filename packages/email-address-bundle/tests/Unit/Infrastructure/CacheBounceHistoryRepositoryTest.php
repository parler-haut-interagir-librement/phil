<?php

declare(strict_types=1);

namespace Phil\EmailAddressBundle\Tests\Unit\Infrastructure;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Phil\EmailAddressBundle\Infrastructure\Cache\CacheBounceHistoryRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;

#[CoversClass(CacheBounceHistoryRepository::class)]
final class CacheBounceHistoryRepositoryTest extends TestCase
{
    public function testAKeyIsClaimedOnceWhileItsClaimLasts(): void
    {
        $pool = new ArrayAdapter();
        $history = new CacheBounceHistoryRepository($pool);
        $until = new DateTimeImmutable('+1 hour');

        self::assertTrue($history->claim('notice', $until));
        self::assertFalse($history->claim('notice', $until));
        self::assertTrue($history->claim('other', $until));
        self::assertTrue($history->claim('past', new DateTimeImmutable('-1 second')));
        self::assertTrue($history->claim('past', new DateTimeImmutable('+1 hour')));
        self::assertArrayHasKey('phil_email_address.claim.'.hash('xxh128', 'notice'), $pool->getValues());
    }

    public function testTheSoftBouncesWithinTheWindowAreCounted(): void
    {
        $pool = new ArrayAdapter();
        $history = new CacheBounceHistoryRepository($pool);
        $now = new DateTimeImmutable();

        self::assertSame(1, $history->recordSoftBounce('ada', 'n1', $now->modify('-10 days'), $now->modify('-40 days')));
        self::assertSame(2, $history->recordSoftBounce('ada', 'n2', $now->modify('-5 days'), $now->modify('-35 days')));
        self::assertSame(1, $history->recordSoftBounce('grace', 'n3', $now, $now->modify('-30 days')));
        self::assertSame(2, $history->recordSoftBounce('ada', 'n4', $now, $now->modify('-7 days')));
        self::assertSame(3, $history->recordSoftBounce('ada', 'n5', $now, $now->modify('-5 days')));

        $key = 'phil_email_address.soft.'.hash('xxh128', 'ada');
        self::assertArrayHasKey($key, $pool->getValues());
        self::assertSame([
            hash('xxh128', 'n2') => $now->modify('-5 days')->getTimestamp(),
            hash('xxh128', 'n4') => $now->getTimestamp(),
            hash('xxh128', 'n5') => $now->getTimestamp(),
        ], $pool->getItem($key)->get());

        $history->forgetSoftBounces('ada');
        self::assertSame(1, $history->recordSoftBounce('ada', 'n6', $now, $now->modify('-30 days')));
        self::assertSame(2, $history->recordSoftBounce('grace', 'n7', $now, $now->modify('-30 days')));
    }

    public function testAReleasedKeyIsClaimedAgain(): void
    {
        $history = new CacheBounceHistoryRepository(new ArrayAdapter());
        $until = new DateTimeImmutable('+1 hour');
        $history->claim('notice', $until);
        $history->claim('other', $until);

        $history->release('notice');

        self::assertTrue($history->claim('notice', $until));
        self::assertFalse($history->claim('other', $until));
    }

    public function testTheSameNoticeCountsOnce(): void
    {
        $history = new CacheBounceHistoryRepository(new ArrayAdapter());
        $now = new DateTimeImmutable();

        self::assertSame(1, $history->recordSoftBounce('ada', 'notice', $now, $now->modify('-30 days')));
        self::assertSame(1, $history->recordSoftBounce('ada', 'notice', $now, $now->modify('-30 days')));
        self::assertSame(2, $history->recordSoftBounce('ada', 'other', $now, $now->modify('-30 days')));
    }

    public function testTwoWorkersNeverClaimTheSameNotice(): void
    {
        $pool = new InterleavingPool();
        $history = new CacheBounceHistoryRepository($pool, new LockFactory(new ExclusiveLockStore()));
        $until = new DateTimeImmutable('+1 hour');
        $second = $this->whileAnotherReads($pool, static fn (): bool => $history->claim('notice', $until));

        self::assertTrue($history->claim('notice', $until));
        self::assertFalse($second());
    }

    public function testTwoWorkersNeverLoseASoftBounce(): void
    {
        $pool = new InterleavingPool();
        $history = new CacheBounceHistoryRepository($pool, new LockFactory(new ExclusiveLockStore()));
        $now = new DateTimeImmutable();
        $since = $now->modify('-1 day');
        $second = $this->whileAnotherReads($pool, static fn (): int => $history->recordSoftBounce('ada', 'n2', $now, $since));

        self::assertSame(1, $history->recordSoftBounce('ada', 'n1', $now, $since));
        self::assertSame(2, $second());
    }

    public function testAReleaseAndAForgettingWaitForTheWorkerThatHoldsTheKey(): void
    {
        $pool = new InterleavingPool();
        $history = new CacheBounceHistoryRepository($pool, new LockFactory(new ExclusiveLockStore()));
        $now = new DateTimeImmutable();
        $since = $now->modify('-1 day');

        $release = $this->whileAnotherReads($pool, static function () use ($history): true {
            $history->release('notice');

            return true;
        });
        $history->claim('notice', $now->modify('+1 day'));
        $release();
        self::assertTrue($history->claim('notice', $now->modify('+1 day')));

        $forget = $this->whileAnotherReads($pool, static function () use ($history): true {
            $history->forgetSoftBounces('ada');

            return true;
        });
        $history->recordSoftBounce('ada', 'n1', $now, $since);
        $forget();
        self::assertSame(1, $history->recordSoftBounce('ada', 'n2', $now, $since));
    }

    public function testOtherKeysDoNotWait(): void
    {
        $pool = new InterleavingPool();
        $history = new CacheBounceHistoryRepository($pool, new LockFactory(new ExclusiveLockStore()));
        $until = new DateTimeImmutable('+1 hour');
        $claimed = false;
        $pool->between(static function () use ($history, $until, &$claimed): void {
            $claimed = $history->claim('other', $until);
        });

        self::assertTrue($history->claim('notice', $until));
        self::assertTrue($claimed);
    }

    public function testTheLockIsGivenBackWhenThePoolFails(): void
    {
        $pool = new InterleavingPool();
        $history = new CacheBounceHistoryRepository($pool, new LockFactory(new ExclusiveLockStore()));
        $until = new DateTimeImmutable('+1 hour');
        $pool->between(static fn (): never => throw new RuntimeException('The pool failed.'));

        try {
            $history->claim('notice', $until);
            self::fail('The failure of the pool reaches the caller.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The pool failed.', $runtimeException->getMessage());
        }

        self::assertTrue($history->claim('notice', $until));
    }

    public function testTheLockWaitsAndExpiresAfterTenSeconds(): void
    {
        $lock = $this->createMock(SharedLockInterface::class);
        $lock->expects($this->once())->method('acquire')->with(true)->willReturn(true);
        $lock->expects($this->once())->method('release');

        $locks = $this->createMock(LockFactory::class);
        $locks->expects($this->once())->method('createLock')->with('phil_email_address.claim.'.hash('xxh128', 'notice'), 10.0)->willReturn($lock);

        self::assertTrue(new CacheBounceHistoryRepository(new ArrayAdapter(), $locks)->claim('notice', new DateTimeImmutable('+1 hour')));
    }

    public function testTheTimesKeptByAnEarlierVersionStillCount(): void
    {
        $pool = new ArrayAdapter();
        $now = new DateTimeImmutable();
        $pool->save($pool->getItem('phil_email_address.soft.'.hash('xxh128', 'ada'))->set([$now->getTimestamp(), $now->getTimestamp()]));

        self::assertSame(3, new CacheBounceHistoryRepository($pool)->recordSoftBounce('ada', 'notice', $now, $now->modify('-1 day')));
    }

    public function testASoftBounceCountsToTheLastSecondOfTheWindow(): void
    {
        $clock = new MockClock('2026-11-20 10:00:00');
        $history = new CacheBounceHistoryRepository(new ArrayAdapter(clock: $clock));

        $history->recordSoftBounce('ada', 'n1', $clock->now(), $clock->now()->sub(new DateInterval('P1D')));

        $clock->modify('+1 day');
        self::assertSame(2, $history->recordSoftBounce('ada', 'n2', $clock->now(), $clock->now()->sub(new DateInterval('P1D'))));
        $clock->modify('+1 day +1 second');
        self::assertSame(1, $history->recordSoftBounce('ada', 'n3', $clock->now(), $clock->now()->sub(new DateInterval('P1D'))));
    }

    public function testAWindowOfThirtyOneDaysLastsThroughFebruary(): void
    {
        $clock = new MockClock('2027-02-10 10:00:00');
        $history = new CacheBounceHistoryRepository(new ArrayAdapter(clock: $clock));
        $window = new DateInterval('P31D');

        $history->recordSoftBounce('ada', 'n1', $clock->now(), $clock->now()->sub($window));
        $clock->modify('2027-03-12 10:00:00');
        self::assertSame(2, $history->recordSoftBounce('ada', 'n2', $clock->now(), $clock->now()->sub($window)));
    }

    public function testTheSoftBouncesLeaveThePoolFourDaysAfterTheWindow(): void
    {
        $clock = new MockClock('2026-11-20 10:00:00');
        $pool = new ArrayAdapter(clock: $clock);
        new CacheBounceHistoryRepository($pool)->recordSoftBounce('ada', 'n1', $clock->now(), $clock->now()->modify('-1 day'));
        $key = 'phil_email_address.soft.'.hash('xxh128', 'ada');

        $clock->modify('+5 days -1 second');
        self::assertTrue($pool->getItem($key)->isHit());
        $clock->modify('+1 second');
        self::assertFalse($pool->getItem($key)->isHit());
    }

    public function testTheSoftBouncesExpireWithTheWindow(): void
    {
        $pool = new ArrayAdapter();
        $history = new CacheBounceHistoryRepository($pool);
        $now = new DateTimeImmutable();

        $history->recordSoftBounce('ada', 'n8', $now->modify('-35 days'), $now->modify('-65 days'));

        self::assertFalse($pool->getItem('phil_email_address.soft.'.hash('xxh128', 'ada'))->isHit());
        self::assertSame(1, $history->recordSoftBounce('ada', 'n9', $now, $now->modify('-1 day')));
    }

    public function testWhatThePoolHoldsThatIsNoTimeIsDropped(): void
    {
        $pool = new ArrayAdapter();
        $key = 'phil_email_address.soft.'.hash('xxh128', 'ada');
        $now = new DateTimeImmutable();
        $pool->save($pool->getItem($key)->set(['x', $now->getTimestamp(), 1.5]));
        $pool->save($pool->getItem('phil_email_address.soft.'.hash('xxh128', 'grace'))->set('spoiled'));

        $history = new CacheBounceHistoryRepository($pool);

        self::assertSame(2, $history->recordSoftBounce('ada', 'n10', $now, $now->modify('-1 day')));
        self::assertSame(1, $history->recordSoftBounce('grace', 'n11', $now, $now->modify('-1 day')));
    }

    /**
     * Runs a call while another reads the pool: refused the lock, it waits for the first to end, which the closure
     * returned stands for.
     *
     * @template T
     *
     * @param Closure(): T $call
     *
     * @return Closure(): T
     */
    private function whileAnotherReads(InterleavingPool $pool, Closure $call): Closure
    {
        $results = [];
        $pool->between(static function () use ($call, &$results): void {
            try {
                $results[] = $call();
            } catch (LockConflictedException) {
                // Another worker would wait here.
            }
        });

        return static function () use ($call, &$results): mixed {
            return [] === $results ? $call() : $results[0];
        };
    }
}
