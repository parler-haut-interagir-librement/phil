<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryWikiRepository::class)]
final class InMemoryWikiRepositoryTest extends RepositoryContract
{
    private InMemoryWikiRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new InMemoryWikiRepository();
    }

    #[Override]
    protected function store(): WikiRepositoryInterface
    {
        return $this->repository;
    }

    #[Override]
    protected function refresh(): void
    {
    }

    public function testLinksOfARemovedPageCountNoBacklink(): void
    {
        $this->repository->replaceLinks(self::P1, [new Link(self::P1, 'w', 'target', 'Target')]);
        $this->repository->replaceCategories(self::P1, [new Category(self::P1, 'w', 'C')]);

        self::assertSame([], $this->repository->linking('w', ['target'], 10, 0));
        self::assertSame([], $this->repository->inCategory('w', 'c', 10, 0));
    }
}
