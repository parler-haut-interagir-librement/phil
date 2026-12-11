<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\MediaBundle\Domain\Model\Media;

/**
 * A photo as a page shows it: with its medium, and the text read in its place, the photo's own or the medium's.
 */
final readonly class PhotoView
{
    public function __construct(
        public Photo $photo,
        public Media $media,
        public ?string $alt,
    ) {
    }
}
