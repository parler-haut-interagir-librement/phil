<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryProfileRepository::class)]
final class InMemoryRepositoryTest extends RepositoryContract
{
    private InMemoryProfileRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new InMemoryProfileRepository();
    }

    #[Override]
    protected function store(): ProfileRepositoryInterface
    {
        return $this->repository;
    }

    #[Override]
    protected function refresh(): void
    {
    }
}
