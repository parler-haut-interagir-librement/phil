<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use Override;
use Phil\SeriesBundle\Application\EntryProgress;
use Phil\SeriesBundle\Application\ReaderPrivacy;
use Phil\SeriesBundle\Application\ReadingProgress;
use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Tests\Unit\Fixture\CopyingRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The same checks over a store that keeps copies: a change the services make without saving it is lost.
 */
#[CoversClass(ReadingTracker::class)]
#[CoversClass(ReadingProgress::class)]
#[CoversClass(EntryProgress::class)]
#[CoversClass(ReaderPrivacy::class)]
final class CopyingSeriesReadingTest extends ReadingContract
{
    private CopyingRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new CopyingRepository();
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
