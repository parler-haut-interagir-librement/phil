<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use Phil\GalleryBundle\Domain\Model\Album;

/**
 * One page of an album's photos, in their order: a photo whose medium is gone is left out, the total still counting
 * it.
 */
final readonly class AlbumPage
{
    /**
     * @param list<PhotoView> $photos
     */
    public function __construct(
        public Album $album,
        public array $photos,
        public int $total,
        public int $limit,
        public int $offset,
    ) {
    }

    public function hasNext(): bool
    {
        return $this->offset + $this->limit < $this->total;
    }
}
