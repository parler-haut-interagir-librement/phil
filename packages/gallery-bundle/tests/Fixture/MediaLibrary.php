<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Fixture;

use DateTimeImmutable;
use Override;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Model\MediaVersion;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;

/**
 * The media of a test, kept in memory: images with or without their alternative text, and a document.
 */
final class MediaLibrary implements MediaRepository
{
    /** @var array<string, Media> */
    private array $media = [];

    public function image(?string $alt = 'A medium', int $width = 800, int $height = 600): Media
    {
        return $this->add(FileInfo::of('photo.jpg', 'image/jpeg', 1_000, $width, $height), $alt);
    }

    public function document(): Media
    {
        return $this->add(FileInfo::of('notes.pdf', 'application/pdf', 1_000), 'Notes');
    }

    public function forget(Media $media): void
    {
        unset($this->media[$media->id]);
    }

    #[Override]
    public function save(Media|MediaVersion|MediaCollection ...$objects): void
    {
    }

    #[Override]
    public function remove(Media|MediaCollection ...$objects): void
    {
    }

    #[Override]
    public function get(string $id): ?Media
    {
        return $this->media[$id] ?? null;
    }

    #[Override]
    public function getMany(string ...$ids): array
    {
        $found = [];

        foreach ($ids as $id) {
            if (isset($this->media[$id])) {
                $found[$id] = $this->media[$id];
            }
        }

        return $found;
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

    private function add(FileInfo $file, ?string $alt): Media
    {
        $media = Media::upload($file, null, new DateTimeImmutable('2026-12-01 10:00:00'));
        $media->describe('Title', $alt, 'Studio');
        $this->media[$media->id] = $media;

        return $media;
    }
}
