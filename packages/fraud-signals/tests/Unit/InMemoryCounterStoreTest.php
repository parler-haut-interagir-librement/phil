<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\InMemoryCounterStore;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(InMemoryCounterStore::class)]
#[CoversClass(Weight::class)]
#[CoversClass(InvalidConfiguration::class)]
final class InMemoryCounterStoreTest extends TestCase
{
    public function testAWindowCountsUntilItEnds(): void
    {
        $clock = new MockClock('2026-12-04 10:00:00');
        $store = new InMemoryCounterStore($clock);

        self::assertSame(1, $store->hit('a', 60));
        self::assertSame(2, $store->hit('a', 60));
        self::assertSame(1, $store->hit('b', 60));
        $clock->sleep(59);
        self::assertSame(3, $store->hit('a', 60));
        $clock->sleep(1);
        self::assertSame(1, $store->hit('a', 60));
        self::assertSame(2, $store->hit('a', 60));
        self::assertSame(2, $store->count());
    }

    public function testExpiredWindowsGoFirstPastTheBound(): void
    {
        $clock = new MockClock('2026-12-04 10:00:00');
        $store = new InMemoryCounterStore($clock, 3);

        $store->hit('long', 100);
        $store->hit('long', 100);
        $store->hit('short', 10);
        $store->hit('other', 100);

        $clock->sleep(10);
        $store->hit('new', 100);

        self::assertSame(3, $store->count());
        self::assertSame(3, $store->hit('long', 100));
        self::assertSame(2, $store->hit('other', 100));
        self::assertSame(2, $store->hit('new', 100));
    }

    public function testWhatRemainsAfterTheExpiredWindowsIsKept(): void
    {
        $clock = new MockClock('2026-12-04 10:00:00');
        $store = new InMemoryCounterStore($clock, 4);

        $store->hit('a', 10);
        $store->hit('b', 100);
        $store->hit('c', 100);
        $store->hit('d', 10);

        $clock->sleep(10);
        $store->hit('e', 100);

        self::assertSame(3, $store->count());
        self::assertSame(2, $store->hit('b', 100));
        self::assertSame(2, $store->hit('c', 100));
    }

    public function testTheOldestGoesWhenNoneExpired(): void
    {
        $clock = new MockClock('2026-12-04 10:00:00');
        $store = new InMemoryCounterStore($clock, 2);

        $store->hit('first', 100);
        $store->hit('second', 100);
        $store->hit('second', 100);
        $store->hit('third', 100);

        self::assertSame(2, $store->count());
        self::assertSame(3, $store->hit('second', 100));
        self::assertSame(2, $store->hit('third', 100));
        self::assertSame(1, $store->hit('first', 100));
        self::assertSame(1, $store->hit('second', 100));
    }

    public function testAnExpiredKeyIsCountedAgainWithoutEviction(): void
    {
        $clock = new MockClock('2026-12-04 10:00:00');
        $store = new InMemoryCounterStore($clock, 2);

        $store->hit('first', 100);
        $store->hit('second', 10);

        $clock->sleep(10);

        self::assertSame(1, $store->hit('second', 10));
        self::assertSame(2, $store->hit('first', 100));
        self::assertSame(2, $store->count());
    }

    public function testTheBoundIsPositive(): void
    {
        $store = new InMemoryCounterStore(new MockClock(), 1);
        self::assertSame(1, $store->hit('a', 1));
        self::assertSame(1, $store->hit('b', 1));
        self::assertSame(1, $store->count());
        new InMemoryCounterStore(new MockClock(), 10_000_000);

        foreach ([0, 10_000_001] as $bound) {
            try {
                new InMemoryCounterStore(new MockClock(), $bound);
                self::fail('The bound was accepted.');
            } catch (InvalidConfiguration $exception) {
                self::assertSame('The number of keys of the store is 1 to 10000000.', $exception->getMessage());
            }
        }
    }
}
