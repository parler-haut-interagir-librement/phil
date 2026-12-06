<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use Doctrine\ORM\EntityManager;
use Override;
use Phil\SeriesBundle\Application\EntryProgress;
use Phil\SeriesBundle\Application\ReaderPrivacy;
use Phil\SeriesBundle\Application\ReadingProgress;
use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use Phil\SeriesBundle\Tests\Unit\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ReadingTracker::class)]
#[CoversClass(ReadingProgress::class)]
#[CoversClass(EntryProgress::class)]
#[CoversClass(ReaderPrivacy::class)]
final class DoctrineReadingTest extends ReadingContract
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
