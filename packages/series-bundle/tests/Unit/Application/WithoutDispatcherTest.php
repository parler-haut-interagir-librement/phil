<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Application\SeriesCatalog;
use Phil\SeriesBundle\Application\SeriesEntries;
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SeriesCatalog::class)]
#[CoversClass(SeriesEntries::class)]
#[CoversClass(ReadingTracker::class)]
final class WithoutDispatcherTest extends TestCase
{
    public function testTheServicesWorkWithoutAnEventDispatcher(): void
    {
        $repository = new InMemorySeriesRepository();
        $clock = new MockClock('2026-12-03 10:00:00 UTC');
        $catalog = new SeriesCatalog($repository, $clock);
        $entries = new SeriesEntries($repository, $clock);
        $reading = new ReadingTracker($repository, $clock);

        $series = $catalog->create('Course');
        self::assertSame(SeriesStatus::Paused, $catalog->changeStatus($series->id(), SeriesStatus::Paused)->status());
        self::assertSame(1, $entries->add($series->id(), new Target('episode', '1'), 'Pilot')->position());
        $reading->markRead('ana', new Target('episode', '1'));
        self::assertTrue($reading->progress('ana', $series->id())->isFinished());
    }
}
