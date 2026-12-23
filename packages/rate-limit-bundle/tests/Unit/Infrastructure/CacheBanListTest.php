<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Infrastructure;

use Phil\RateLimitBundle\Infrastructure\Ban\CacheBanList;
use Phil\RateLimitBundle\Tests\Unit\Fixture\UnsavingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(CacheBanList::class)]
final class CacheBanListTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testABanCountsDownFromNow(): void
    {
        $clock = new MockClock('2026-12-08 22:00:00');
        $pool = new ArrayAdapter();
        $bans = new CacheBanList($pool, $clock);

        self::assertSame(0, $bans->secondsLeft('ip:abc'));

        $bans->ban('ip:abc', 3600);
        self::assertSame(3600, $bans->secondsLeft('ip:abc'));
        self::assertSame(0, $bans->secondsLeft('ip:def'));
        self::assertSame($clock->now()->getTimestamp() + 3600, $pool->getItem('phil_rate_limit.ban.'.hash('sha256', 'ip:abc'))->get());

        $clock->sleep(3599);
        self::assertSame(1, $bans->secondsLeft('ip:abc'));
        $clock->sleep(2);
        self::assertSame(0, $bans->secondsLeft('ip:abc'), 'A ban the pool still keeps is over at its end.');

        $bans->ban('ip:abc', 60);
        self::assertSame(60, $bans->secondsLeft('ip:abc'), 'A new ban replaces the one before.');
    }

    public function testABanThePoolDoesNotKeepIsAFailure(): void
    {
        $this->expectExceptionObject(new RuntimeException('The cache pool did not save a ban.'));

        new CacheBanList(new UnsavingPool(new ArrayAdapter()), new MockClock())->ban('ip:abc', 60);
    }

    public function testTheItemExpiresWithTheBan(): void
    {
        $pool = new ArrayAdapter();
        new CacheBanList($pool, new MockClock())->ban('{key}', 1);

        $item = $pool->getItem(CacheBanList::PREFIX.hash('sha256', '{key}'));
        self::assertTrue($item->isHit(), 'Any key is stored, whatever PSR-6 reserves.');
        self::assertEqualsWithDelta(microtime(true) + 1, $item->getMetadata()['expiry'] ?? 0, 1);
    }

    public function testAnItemOfAnotherShapeIsNoBan(): void
    {
        $pool = new ArrayAdapter();
        $pool->save($pool->getItem(CacheBanList::PREFIX.hash('sha256', 'ip:abc'))->set('9999999999'));

        self::assertSame(0, new CacheBanList($pool, new MockClock())->secondsLeft('ip:abc'));
    }

    public function testTheGlobalClockByDefault(): void
    {
        $clock = self::mockTime('2026-12-08 22:00:00');
        $bans = new CacheBanList(new ArrayAdapter());

        $bans->ban('ip:abc', 60);

        $clock->sleep(10);

        self::assertSame(50, $bans->secondsLeft('ip:abc'));
    }
}
