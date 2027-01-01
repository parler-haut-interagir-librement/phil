<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\MonitoringBundle\Domain\ValueObject\CheckStreak;
use Phil\MonitoringBundle\Domain\ValueObject\MaintenanceState;
use Phil\MonitoringBundle\Infrastructure\Store\CacheCheckStreakStore;
use Phil\MonitoringBundle\Infrastructure\Store\CacheHeartbeatStore;
use Phil\MonitoringBundle\Infrastructure\Store\CacheMaintenanceStore;
use Phil\MonitoringBundle\Infrastructure\Store\FileMaintenanceStore;
use Phil\MonitoringBundle\Infrastructure\Store\MaintenanceRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(CacheCheckStreakStore::class)]
#[CoversClass(CacheHeartbeatStore::class)]
#[CoversClass(CacheMaintenanceStore::class)]
#[CoversClass(FileMaintenanceStore::class)]
#[CoversClass(MaintenanceRecord::class)]
final class StoresTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-monitoring-'.bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheStreaksOfACachePool(): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $store = new CacheCheckStreakStore($pool);
        $since = new DateTimeImmutable('2026-11-25 10:03:00.123456 UTC');

        self::assertEquals(new CheckStreak(), $store->streak('database.default'));

        $store->save('database.default', new CheckStreak(0, 1, $since));
        self::assertEquals(new CheckStreak(0, 1, $since), $store->streak('database.default'));
        self::assertSame(['phil_monitoring.check_streak.'.hash('xxh128', 'database.default') => ['failures' => 0, 'successes' => 1, 'incident_since' => '2026-11-25T10:03:00.123456+00:00']], $pool->getValues());

        $store->save('database.default', new CheckStreak(2, 0));
        self::assertEquals(new CheckStreak(2, 0), $store->streak('database.default'));
        self::assertEquals(new CheckStreak(), $store->streak('cache.app'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformedStreaks(): iterable
    {
        yield 'not an array' => ['3'];
        yield 'no failures' => [['successes' => 1]];
        yield 'failures not a number' => [['failures' => '2', 'successes' => 0]];
        yield 'negative failures' => [['failures' => -1, 'successes' => 0]];
        yield 'no successes' => [['failures' => 1]];
        yield 'successes not a number' => [['failures' => 0, 'successes' => 1.0]];
        yield 'negative successes' => [['failures' => 0, 'successes' => -1]];
        yield 'unreadable moment' => [['failures' => 3, 'successes' => 0, 'incident_since' => 'yesterday']];
    }

    #[DataProvider('malformedStreaks')]
    public function testAStreakInAnotherShapeIsEmpty(mixed $record): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $pool->save($pool->getItem('phil_monitoring.check_streak.'.hash('xxh128', 'database'))->set($record));

        self::assertEquals(new CheckStreak(), new CacheCheckStreakStore($pool)->streak('database'));
    }

    public function testAStreakWithoutAMomentHasNoIncident(): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $pool->save($pool->getItem('phil_monitoring.check_streak.'.hash('xxh128', 'database'))->set(['failures' => 2, 'successes' => 0, 'incident_since' => 5]));

        self::assertEquals(new CheckStreak(2, 0), new CacheCheckStreakStore($pool)->streak('database'));
    }

    public function testTheHeartbeatsOfACachePool(): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $store = new CacheHeartbeatStore($pool);
        $at = new DateTimeImmutable('2026-11-08 05:00:00.123456 America/Toronto');

        self::assertNull($store->lastBeat('backup'));

        $store->beat('backup', $at);
        self::assertEquals($at, $store->lastBeat('backup'));
        self::assertSame(['phil_monitoring.heartbeat.'.hash('xxh128', 'backup') => ['beat' => '2026-11-08T05:00:00.123456-05:00']], $pool->getValues());
        self::assertNull($store->lastBeat('report'));
    }

    public function testTheAlertOfABeatIsKeptApartFromIt(): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $store = new CacheHeartbeatStore($pool);
        $at = new DateTimeImmutable('2026-11-08 05:00:00.123456 America/Toronto');
        $next = $at->modify('+1 microsecond');
        $store->beat('backup', $at);

        self::assertFalse($store->isAlerted('backup', $at));
        self::assertSame([], $store->deliveries('backup', $at));

        $store->markDelivered('backup', $at, 'chat');
        $store->markDelivered('backup', $at->setTimezone(new DateTimeZone('UTC')), 'email');
        self::assertSame(['chat', 'email'], $store->deliveries('backup', $at));
        self::assertFalse($store->isAlerted('backup', $at));
        self::assertEquals(['beat' => '2026-11-08T05:00:00.123456-05:00'], $pool->getItem('phil_monitoring.heartbeat.'.hash('xxh128', 'backup'))->get());
        self::assertSame(['beat' => '2026-11-08T10:00:00.123456+00:00', 'deliveries' => ['chat', 'email'], 'complete' => false], $pool->getItem(CacheHeartbeatStore::ALERT_KEY_PREFIX.hash('xxh128', 'backup'))->get());

        $store->markAlerted('backup', $at);
        self::assertTrue($store->isAlerted('backup', $at));
        self::assertSame(['chat', 'email'], $store->deliveries('backup', $at));
        self::assertFalse($store->isAlerted('report', $at));

        $store->beat('backup', $next);
        self::assertFalse($store->isAlerted('backup', $next), 'The mark of a beat is not the one of the next.');
        self::assertSame([], $store->deliveries('backup', $next));
        $store->markDelivered('backup', $next, 'sms');
        self::assertSame(['sms'], $store->deliveries('backup', $next));
        self::assertFalse($store->isAlerted('backup', $next));
    }

    public function testAHeartbeatInAnotherShapeIsNoBeat(): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $store = new CacheHeartbeatStore($pool);
        $key = 'phil_monitoring.heartbeat.'.hash('xxh128', 'backup');

        foreach (['yesterday', ['beat' => 'yesterday'], ['beat' => 3]] as $value) {
            $pool->save($pool->getItem($key)->set($value));
            self::assertNull($store->lastBeat('backup'));
        }

        $pool->save($pool->getItem($key)->set(['beat' => '2026-11-08T10:00:00.123456+00:00', 'alerted' => true]));
        self::assertEquals(new DateTimeImmutable('2026-11-08 10:00:00.123456 UTC'), $store->lastBeat('backup'), 'The shape of the versions before 0.7.');
    }

    public function testAnAlertInAnotherShapeIsNoAlert(): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $store = new CacheHeartbeatStore($pool);
        $at = new DateTimeImmutable('2026-11-08 10:00:00 UTC');
        $beat = ['beat' => '2026-11-08T10:00:00.000000+00:00'];

        foreach (['yes', ['complete' => true], $beat, $beat + ['complete' => 1, 'deliveries' => 'chat']] as $value) {
            $pool->save($pool->getItem(CacheHeartbeatStore::ALERT_KEY_PREFIX.hash('xxh128', 'backup'))->set($value));
            self::assertFalse($store->isAlerted('backup', $at));
            self::assertSame([], $store->deliveries('backup', $at));
        }

        $pool->save($pool->getItem(CacheHeartbeatStore::ALERT_KEY_PREFIX.hash('xxh128', 'backup'))->set($beat + ['deliveries' => [3, 'chat']]));
        self::assertSame(['chat'], $store->deliveries('backup', $at));
    }

    public function testTheMaintenanceInACachePool(): void
    {
        $pool = new ArrayAdapter(deepClone: false);
        $store = new CacheMaintenanceStore($pool, new MockClock('2026-11-08 12:00:00 UTC'), 300);
        $state = new MaintenanceState(new DateTimeImmutable('2026-11-08 10:00:00 UTC'), 60);

        self::assertNull($store->current());

        $store->enable($state);
        self::assertEquals($state, $store->current());
        self::assertSame(['phil_monitoring.maintenance' => ['since' => '2026-11-08T10:00:00+00:00', 'retry_after' => 60]], $pool->getValues());

        $pool->save($pool->getItem('phil_monitoring.maintenance')->set('on'));
        self::assertEquals(new MaintenanceState(new DateTimeImmutable('2026-11-08 12:00:00 UTC'), 300), $store->current());

        $store->disable();
        self::assertNull($store->current());
    }

    public function testTheMaintenanceInAFlagFile(): void
    {
        $path = $this->directory.'/var/maintenance.json';
        $store = new FileMaintenanceStore($path, 300);
        $state = new MaintenanceState(new DateTimeImmutable('2026-11-08 10:00:00 UTC'), 60);

        self::assertNull($store->current());

        $store->enable($state);
        self::assertSame('{"since":"2026-11-08T10:00:00+00:00","retry_after":60}', file_get_contents($path));
        self::assertEquals($state, $store->current());

        $store->disable();
        self::assertFileDoesNotExist($path);
        self::assertNull($store->current());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'empty' => [''];
        yield 'not JSON' => ['on'];
        yield 'too deep' => ['{"since":{"a":{"b":1}}}'];
        yield 'another shape' => ['{"since":"yesterday","retry_after":60}'];
        yield 'a record with a nested extra' => ['{"since":"2026-11-08T10:00:00+00:00","retry_after":60,"extra":{"a":1}}'];
    }

    #[DataProvider('unreadable')]
    public function testAnUnreadableFlagFileIsMaintenanceSinceItsLastChange(string $content): void
    {
        $path = $this->directory.'/maintenance.json';
        new Filesystem()->dumpFile($path, $content);
        touch($path, 1_762_596_000);

        self::assertEquals(new MaintenanceState(new DateTimeImmutable('@1762596000'), 300), new FileMaintenanceStore($path, 300)->current());
    }

    public function testAFlagFileThatCannotBeReadIsMaintenanceSinceItsLastChange(): void
    {
        $path = $this->directory.'/maintenance.json';
        new Filesystem()->dumpFile($path, '{"since":"2026-11-08T10:00:00+00:00","retry_after":60}');
        touch($path, 1_762_596_000);
        chmod($path, 0o000);
        clearstatcache();

        if (is_readable($path)) {
            chmod($path, 0o600);
            self::markTestSkipped('The permissions do not bind this user, root in a container.');
        }

        try {
            $state = new FileMaintenanceStore($path, 300)->current();
        } finally {
            chmod($path, 0o600);
        }

        self::assertEquals(new MaintenanceState(new DateTimeImmutable('@1762596000'), 300), $state);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function otherShapes(): iterable
    {
        yield 'a string' => ['on'];
        yield 'no since' => [['retry_after' => 60]];
        yield 'a since of another type' => [['since' => 1, 'retry_after' => 60]];
        yield 'a since of another format' => [['since' => '2026-11-08 10:00', 'retry_after' => 60]];
        yield 'no delay' => [['since' => '2026-11-08T10:00:00+00:00']];
        yield 'a delay of another type' => [['since' => '2026-11-08T10:00:00+00:00', 'retry_after' => '60']];
        yield 'a negative delay' => [['since' => '2026-11-08T10:00:00+00:00', 'retry_after' => -1]];
    }

    #[DataProvider('otherShapes')]
    public function testARecordInAnotherShapeIsTheFallback(mixed $record): void
    {
        $fallback = new MaintenanceState(new DateTimeImmutable('2026-11-08 12:00:00 UTC'), 300);

        self::assertSame($fallback, MaintenanceRecord::decode($record, $fallback));
    }

    public function testARecordOfNoDelay(): void
    {
        $fallback = new MaintenanceState(new DateTimeImmutable('2026-11-08 12:00:00 UTC'), 300);

        self::assertEquals(new MaintenanceState(new DateTimeImmutable('2026-11-08 10:00:00 UTC'), 0), MaintenanceRecord::decode(['since' => '2026-11-08T10:00:00+00:00', 'retry_after' => 0], $fallback));
    }
}
