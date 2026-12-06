<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use Override;
use Phil\SeriesBundle\Application\Ordering;
use Phil\SeriesBundle\Application\SeriesCatalog;
use Phil\SeriesBundle\Application\SeriesEntries;
use Phil\SeriesBundle\Application\SeriesNavigation;
use Phil\SeriesBundle\Application\SeriesSeasons;
use Phil\SeriesBundle\Application\TableOfContents;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use Phil\SeriesBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\SeriesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SeriesCatalog::class)]
#[CoversClass(SeriesSeasons::class)]
#[CoversClass(SeriesEntries::class)]
#[CoversClass(SeriesNavigation::class)]
#[CoversClass(TableOfContents::class)]
#[CoversClass(Ordering::class)]
final class InMemorySeriesEditingTest extends SeriesEditingContract
{
    use AssertsThrown;

    private InMemorySeriesRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemorySeriesRepository();
        parent::setUp();
    }

    #[Override]
    protected function store(): SeriesRepositoryInterface
    {
        return $this->repository;
    }

    #[Override]
    protected function refresh(): void
    {
    }

    public function testASeriesHoldsTenThousandEntriesAtMost(): void
    {
        [$id] = $this->world->series('Course');
        $now = $this->world->clock->now();

        for ($i = 1; $i < SeriesEntries::MAX_ENTRIES; ++$i) {
            $this->repository->saveEntry(new Entry(\sprintf('01JKE%021d', $i), $id, World::lesson((string) $i), 'L', $i, $now));
        }

        self::assertSame(SeriesEntries::MAX_ENTRIES, $this->world->entries->add($id, World::lesson('last'), 'Last')->position());
        self::assertThrown(SeriesRuleBroken::class, 'at most 10000 entries', fn (): Entry => $this->world->entries->add($id, World::lesson('more'), 'More'));
    }
}
