<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Infrastructure\Memory\InMemoryRoadmapRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryRoadmapRepository::class)]
final class InMemoryRoadmapRepositoryTest extends RepositoryContract
{
    private InMemoryRoadmapRepository $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryRoadmapRepository();
    }

    #[Override]
    protected function store(): RoadmapRepositoryInterface
    {
        return $this->store;
    }

    #[Override]
    protected function refresh(): void
    {
    }
}
