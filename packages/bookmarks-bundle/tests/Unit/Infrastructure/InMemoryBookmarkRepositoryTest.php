<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryBookmarkRepository::class)]
final class InMemoryBookmarkRepositoryTest extends RepositoryContract
{
    private InMemoryBookmarkRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new InMemoryBookmarkRepository();
    }

    #[Override]
    protected function store(): BookmarkRepositoryInterface
    {
        return $this->repository;
    }

    #[Override]
    protected function refresh(): void
    {
    }
}
