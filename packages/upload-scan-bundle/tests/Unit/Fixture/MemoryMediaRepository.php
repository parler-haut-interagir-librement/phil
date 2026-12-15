<?php

declare(strict_types=1);

namespace Phil\UploadScanBundle\Tests\Unit\Fixture;

use Override;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Model\MediaVersion;
use Phil\MediaBundle\Domain\Repository\MediaRepository;

/**
 * The media library's repository without a database: what an upload saves, and nothing else.
 */
final class MemoryMediaRepository implements MediaRepository
{
    /** @var list<Media|MediaVersion|MediaCollection> */
    public array $saved = [];

    #[Override]
    public function save(Media|MediaVersion|MediaCollection ...$objects): void
    {
        array_push($this->saved, ...array_values($objects));
    }

    #[Override]
    public function remove(Media|MediaCollection ...$objects): void
    {
    }

    #[Override]
    public function get(string $id): ?Media
    {
        return null;
    }

    #[Override]
    public function getMany(string ...$ids): array
    {
        return [];
    }

    #[Override]
    public function collection(string $key): ?MediaCollection
    {
        return null;
    }

    #[Override]
    public function collections(): array
    {
        return [];
    }

    #[Override]
    public function inCollection(?MediaCollection $collection, int $limit = 50, int $offset = 0): array
    {
        return [];
    }

    #[Override]
    public function versions(Media $media): array
    {
        return [];
    }
}
