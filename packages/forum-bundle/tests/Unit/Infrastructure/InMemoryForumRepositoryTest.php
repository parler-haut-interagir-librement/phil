<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Infrastructure\Memory\InMemoryForumRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryForumRepository::class)]
final class InMemoryForumRepositoryTest extends RepositoryContract
{
    private InMemoryForumRepository $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryForumRepository();
    }

    #[Override]
    protected function store(): ForumRepositoryInterface
    {
        return $this->store;
    }

    /**
     * The memory store keeps the objects themselves: there is nothing to forget.
     */
    #[Override]
    protected function refresh(): void
    {
    }
}
