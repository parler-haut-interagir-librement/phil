<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use Doctrine\ORM\EntityManager;
use Override;
use Phil\SeriesBundle\Application\Ordering;
use Phil\SeriesBundle\Application\SeriesCatalog;
use Phil\SeriesBundle\Application\SeriesEntries;
use Phil\SeriesBundle\Application\SeriesNavigation;
use Phil\SeriesBundle\Application\SeriesSeasons;
use Phil\SeriesBundle\Application\TableOfContents;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use Phil\SeriesBundle\Tests\Unit\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SeriesCatalog::class)]
#[CoversClass(SeriesSeasons::class)]
#[CoversClass(SeriesEntries::class)]
#[CoversClass(SeriesNavigation::class)]
#[CoversClass(TableOfContents::class)]
#[CoversClass(Ordering::class)]
final class DoctrineSeriesEditingTest extends SeriesEditingContract
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = Sqlite::entityManager();
        parent::setUp();
    }

    #[Override]
    protected function store(): SeriesRepositoryInterface
    {
        return new DoctrineSeriesRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }
}
