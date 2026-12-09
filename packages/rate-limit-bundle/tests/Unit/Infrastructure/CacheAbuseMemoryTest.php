<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Infrastructure;

use Phil\RateLimitBundle\Infrastructure\Abuse\CacheAbuseMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CacheAbuseMemory::class)]
final class CacheAbuseMemoryTest extends TestCase
{
    public function testAFingerprintIsNewOnceAWindow(): void
    {
        $clock = new MockClock('2026-12-09 10:00:00');
        $memory = new CacheAbuseMemory(new ArrayAdapter(), $clock);

        self::assertTrue($memory->isNew('a', 60));
        self::assertFalse($memory->isNew('a', 60));
        self::assertTrue($memory->isNew('b', 60));

        $clock->sleep(59);
        self::assertFalse($memory->isNew('a', 60));

        $clock->sleep(1);
        self::assertTrue($memory->isNew('a', 60), 'The window ends on its last second, even if the pool keeps the item.');
        self::assertFalse($memory->isNew('a', 60));
    }

    public function testTheFingerprintIsKeptAsItsHashUntilTheEndOfItsWindow(): void
    {
        $pool = new ArrayAdapter();
        $memory = new CacheAbuseMemory($pool, new MockClock('@1000'));
        $fingerprint = "rate_limit.refused\0{203.0.113.0}\0search";

        $memory->isNew($fingerprint, 30);

        self::assertSame([CacheAbuseMemory::PREFIX.hash('sha256', $fingerprint) => serialize(1030)], $pool->getValues());
    }

    public function testTheGlobalClockIsReadWithoutOne(): void
    {
        $memory = new CacheAbuseMemory(new ArrayAdapter());

        self::assertTrue($memory->isNew('a', 60));
        self::assertFalse($memory->isNew('a', 60));
    }
}
