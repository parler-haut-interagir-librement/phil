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
use Phil\SeriesBundle\Tests\Unit\Fixture\CopyingRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The same checks over a store that keeps copies: a change the services make without saving it is lost.
 */
#[CoversClass(SeriesCatalog::class)]
#[CoversClass(SeriesSeasons::class)]
#[CoversClass(SeriesEntries::class)]
#[CoversClass(SeriesNavigation::class)]
#[CoversClass(TableOfContents::class)]
#[CoversClass(Ordering::class)]
final class CopyingSeriesEditingTest extends SeriesEditingContract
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
