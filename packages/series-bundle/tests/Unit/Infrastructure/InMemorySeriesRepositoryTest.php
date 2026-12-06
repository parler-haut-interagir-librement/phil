<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemorySeriesRepository::class)]
final class InMemorySeriesRepositoryTest extends RepositoryContract
{
    private InMemorySeriesRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new InMemorySeriesRepository();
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
