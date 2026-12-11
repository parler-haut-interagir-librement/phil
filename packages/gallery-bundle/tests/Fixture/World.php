<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Fixture;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Contract\GalleryPolicy;
use Phil\GalleryBundle\Application\GalleryDesk;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy;
use Symfony\Component\Clock\MockClock;

/**
 * A gallery for a test: albums kept apart from the objects in hand, the media library, the editor `editor`, and a clock that moves when asked.
 */
final readonly class World
{
    public const string EDITOR = 'editor';

    public GalleryDesk $desk;

    public MediaLibrary $media;

    public MockClock $clock;

    /**
     * @param int<1, max> $maxPhotos
     */
    public function __construct(
        public GalleryRepository $repository = new Detached(),
        ?GalleryPolicy $policy = null,
        int $maxPhotos = 2_000,
    ) {
        $this->media = new MediaLibrary();
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-10 12:00:00 UTC'));
        $this->desk = new GalleryDesk($repository, $policy ?? new ConfiguredGalleryPolicy([self::EDITOR]), $this->media, $this->clock, $maxPhotos);
    }
}
