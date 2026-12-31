<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\HttpCacheTagsBundle\Infrastructure\Cache\CachePurgeCursor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CachePurgeCursor::class)]
final class CachePurgeCursorTest extends TestCase
{
    public function testTheLastRunIsKeptWithoutAnExpiry(): void
    {
        $clock = new MockClock('2026-12-17 12:00:00+00:00');
        $pool = new ArrayAdapter(clock: $clock);
        $cursor = new CachePurgeCursor($pool);
        self::assertNull($cursor->last());

        $cursor->advance(new DateTimeImmutable('2026-12-17 07:00:00-05:00'));
        $clock->modify('+1 year');
        self::assertEquals(new DateTimeImmutable('2026-12-17 12:00:00+00:00'), $cursor->last());
        self::assertTrue($pool->hasItem('phil_http_cache_tags.purge_cursor'));

        $cursor->advance(new DateTimeImmutable('2026-12-17 12:01:00+00:00'));
        self::assertEquals(new DateTimeImmutable('2026-12-17 12:01:00+00:00'), new CachePurgeCursor($pool)->last());

        $pool->clear();
        self::assertNull($cursor->last());
    }

    public function testAnItemOfAnotherShapeIsNoRun(): void
    {
        $pool = new ArrayAdapter();
        $pool->save($pool->getItem('phil_http_cache_tags.purge_cursor')->set('yesterday'));

        self::assertNull(new CachePurgeCursor($pool)->last());
    }
}
