<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Infrastructure\Memory\InMemoryGalleryRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryGalleryRepository::class)]
final class InMemoryGalleryRepositoryTest extends RepositoryContract
{
    private InMemoryGalleryRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new InMemoryGalleryRepository();
    }

    #[Override]
    protected function store(): GalleryRepository
    {
        return $this->repository;
    }

    #[Override]
    protected function refresh(): void
    {
    }
}
