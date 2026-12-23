<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Fixture;

use Override;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Model\MediaVersion;
use Phil\MediaBundle\Domain\Repository\MediaRepository;

/**
 * The media of phil/media-bundle in memory: only what the press kit reads of them.
 */
final class MemoryMediaRepository implements MediaRepository
{
    /** @var array<string, Media> */
    private array $media = [];

    #[Override]
    public function save(Media|MediaVersion|MediaCollection ...$objects): void
    {
        foreach ($objects as $object) {
            if ($object instanceof Media) {
                $this->media[$object->id] = $object;
            }
        }
    }

    #[Override]
    public function remove(Media|MediaCollection ...$objects): void
    {
        foreach ($objects as $object) {
            if ($object instanceof Media) {
                unset($this->media[$object->id]);
            }
        }
    }

    #[Override]
    public function get(string $id): ?Media
    {
        return $this->media[$id] ?? null;
    }

    #[Override]
    public function getMany(string ...$ids): array
    {
        return array_intersect_key($this->media, array_flip($ids));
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
