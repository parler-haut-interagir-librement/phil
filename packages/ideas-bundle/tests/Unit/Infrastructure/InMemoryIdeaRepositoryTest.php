<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Infrastructure\Memory\InMemoryIdeaRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryIdeaRepository::class)]
final class InMemoryIdeaRepositoryTest extends RepositoryContract
{
    private InMemoryIdeaRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new InMemoryIdeaRepository();
    }

    #[Override]
    protected function store(): IdeaRepositoryInterface
    {
        return $this->repository;
    }

    #[Override]
    protected function refresh(): void
    {
    }
}
