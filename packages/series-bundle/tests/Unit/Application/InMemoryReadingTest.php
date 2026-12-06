<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use Override;
use Phil\SeriesBundle\Application\EntryProgress;
use Phil\SeriesBundle\Application\ReaderPrivacy;
use Phil\SeriesBundle\Application\ReadingProgress;
use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ReadingTracker::class)]
#[CoversClass(ReadingProgress::class)]
#[CoversClass(EntryProgress::class)]
#[CoversClass(ReaderPrivacy::class)]
final class InMemoryReadingTest extends ReadingContract
{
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
}
