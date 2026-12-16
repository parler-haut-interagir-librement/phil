<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\FraudSignalsBundle\Infrastructure\Cache\CacheCounterStore;
use Phil\FraudSignalsBundle\Tests\Fixture\RecordingLockStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;

#[CoversClass(CacheCounterStore::class)]
final class CacheCounterStoreTest extends TestCase
{
    public function testAWindowCountsItsSubmissionsUntilItCloses(): void
    {
        $clock = new MockClock('2026-12-15 10:00:00');
        $store = new CacheCounterStore(new ArrayAdapter(clock: $clock), $clock);

        self::assertSame(1, $store->hit('velocity.email:a', 60));
        self::assertSame(2, $store->hit('velocity.email:a', 60));
        self::assertSame(1, $store->hit('velocity.email:b', 60));

        $clock->sleep(59);
        self::assertSame(3, $store->hit('velocity.email:a', 60), 'the window lasts from its first submission');

        $clock->sleep(1);
        self::assertSame(1, $store->hit('velocity.email:a', 60), 'the next submission after the window opens a new one');
        self::assertSame(2, $store->hit('velocity.email:a', 60));
    }

    public function testTheItemExpiresWithItsWindowAndHidesTheKey(): void
    {
        $clock = new MockClock('2026-12-15 10:00:00');
        $pool = new ArrayAdapter(clock: $clock);
        $store = new CacheCounterStore($pool, $clock);

        $store->hit('velocity.ip-network:a@b{c}', 600);

        $clock->sleep(100);
        $store->hit('velocity.ip-network:a@b{c}', 600);

        $values = $pool->getValues();
        self::assertCount(1, $values);
        $key = (string) array_key_first($values);
        self::assertSame('phil_fraud_signals.'.hash('sha256', 'velocity.ip-network:a@b{c}'), $key);
        self::assertSame([2, $clock->now()->getTimestamp() + 500], $pool->getItem($key)->get());
        self::assertEqualsWithDelta(500, $this->expiry($pool, $key) - $clock->now()->getTimestamp(), 1.0, 'the item lives as long as its window');
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadableValues(): iterable
    {
        yield 'a string' => ['3'];
        yield 'an empty array' => [[]];
        yield 'one value' => [[3]];
        yield 'a count that is not an integer' => [['3', 2_000_000_000]];
        yield 'an end that is not an integer' => [[3, '2000000000']];
        yield 'a closed window' => [[3, 1_765_792_800]];
        yield 'an end without a count' => [[1 => 2_000_000_000]];
    }

    #[DataProvider('unreadableValues')]
    public function testAValueThatIsNoOpenWindowOpensANewOne(mixed $value): void
    {
        $clock = new MockClock('2026-12-15 10:00:00');
        $pool = new ArrayAdapter(clock: $clock);
        $key = 'phil_fraud_signals.'.hash('sha256', 'k');
        $pool->save($pool->getItem($key)->set($value));

        self::assertSame(1, new CacheCounterStore($pool, $clock)->hit('k', 60));
        self::assertSame([1, $clock->now()->getTimestamp() + 60], $pool->getItem($key)->get());
    }

    public function testAWindowThatEndsNowIsClosed(): void
    {
        $clock = new MockClock('2026-12-15 10:00:00');
        $pool = new ArrayAdapter(clock: $clock);
        $key = 'phil_fraud_signals.'.hash('sha256', 'k');
        $pool->save($pool->getItem($key)->set([5, $clock->now()->getTimestamp()]));

        self::assertSame(1, new CacheCounterStore($pool, $clock)->hit('k', 60));
    }

    public function testAKeyIsCountedUnderItsLock(): void
    {
        $locks = new RecordingLockStore();
        $store = new CacheCounterStore(new ArrayAdapter(), new MockClock(), new LockFactory($locks));

        $store->hit('k', 60);

        $resource = 'phil_fraud_signals.'.hash('sha256', 'k');
        self::assertSame(['wait '.$resource, 'delete '.$resource], $locks->calls);
    }

    public function testTheLockIsReleasedWhenTheCacheFails(): void
    {
        $locks = new RecordingLockStore();
        $pool = new class extends ArrayAdapter {
            #[Override]
            public function save(CacheItemInterface $item): bool
            {
                throw new RuntimeException('The cache is down.');
            }
        };
        $store = new CacheCounterStore($pool, new MockClock(), new LockFactory($locks));

        try {
            $store->hit('k', 60);
            self::fail('The failure of the cache goes up.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The cache is down.', $runtimeException->getMessage());
        }

        self::assertCount(2, $locks->calls);
        self::assertStringStartsWith('delete ', $locks->calls[1]);
    }

    private function expiry(ArrayAdapter $pool, string $key): float
    {
        $expiries = (fn (): array => $this->expiries)->call($pool);
        self::assertIsArray($expiries);
        self::assertArrayHasKey($key, $expiries);
        self::assertIsFloat($expiries[$key]);

        return $expiries[$key];
    }
}
