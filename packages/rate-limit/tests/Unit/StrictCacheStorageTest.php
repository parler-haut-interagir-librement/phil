<?php

declare(strict_types=1);

namespace Phil\RateLimit\Tests\Unit;

use Phil\RateLimit\Exception\StoreUnavailable;
use Phil\RateLimit\StrictCacheStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

#[CoversClass(StrictCacheStorage::class)]
#[CoversClass(StoreUnavailable::class)]
final class StrictCacheStorageTest extends TestCase
{
    public function testACountIsKeptReadBackAndDeleted(): void
    {
        $storage = new StrictCacheStorage(new ArrayAdapter());
        $state = new ExpiringState('client {of} any/shape', 60);
        self::assertNull($storage->fetch($state->getId()));

        $storage->save($state);

        self::assertEquals($state, $storage->fetch($state->getId()));
        self::assertNull($storage->fetch('another'));

        $storage->delete($state->getId());

        self::assertNull($storage->fetch($state->getId()));
    }

    public function testACountExpiresWithItsState(): void
    {
        $clock = new MockClock('2026-12-23 12:00:00 UTC');
        $storage = new StrictCacheStorage(new ArrayAdapter(clock: $clock));
        $storage->save(new ExpiringState('minute', 60));
        $storage->save(new ExpiringState('forever', null));

        $clock->sleep(59);
        self::assertInstanceOf(ExpiringState::class, $storage->fetch('minute'));

        $clock->sleep(2);
        self::assertNull($storage->fetch('minute'));
        self::assertInstanceOf(ExpiringState::class, $storage->fetch('forever'));
    }

    public function testAnItemThatIsNotACountIsANewKey(): void
    {
        $pool = new ArrayAdapter();
        $pool->save($pool->getItem(hash('sha256', 'client'))->set('something else'));

        self::assertNull(new StrictCacheStorage($pool)->fetch('client'));
    }

    public function testALimiterCountsInIt(): void
    {
        $limiter = new RateLimiterFactory(['id' => 'api', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'], new StrictCacheStorage(new ArrayAdapter()))->create('client');

        self::assertTrue($limiter->consume()->isAccepted());
        self::assertFalse($limiter->consume()->isAccepted());
    }

    public function testAPoolThatKeepsNothingFailsTheConsumptionThatSymfonyLetsThrough(): void
    {
        $options = ['id' => 'api', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'];
        $pool = new UnsavingPool(new ArrayAdapter());
        $symfony = new RateLimiterFactory($options, new CacheStorage($pool))->create('client');

        self::assertTrue($symfony->consume()->isAccepted());
        self::assertTrue($symfony->consume()->isAccepted(), 'Symfony counts nothing, past the limit of one.');

        $this->expectExceptionObject(StoreUnavailable::notSaved());

        new RateLimiterFactory($options, new StrictCacheStorage($pool))->create('client')->consume();
    }

    public function testADeletionThatFailsIsReported(): void
    {
        $this->expectExceptionObject(StoreUnavailable::notDeleted());

        new StrictCacheStorage(new UnsavingPool(new ArrayAdapter()))->delete('client');
    }

    public function testTheMessages(): void
    {
        self::assertSame('The cache pool did not save the count of a rate limit.', StoreUnavailable::notSaved()->getMessage());
        self::assertSame('The cache pool did not delete the count of a rate limit.', StoreUnavailable::notDeleted()->getMessage());
    }
}
