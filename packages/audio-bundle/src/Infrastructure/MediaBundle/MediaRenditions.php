<?php

declare(strict_types=1);

namespace Phil\AudioBundle\Infrastructure\MediaBundle;

use Override;
use Phil\AudioBundle\Application\Contract\RenditionStore;
use Phil\MediaBundle\Application\Contract\DerivedFiles;

/**
 * The renditions and the waveform of an audio file, deleted by phil/media-bundle with the medium they were made from
 * (0.7 and later).
 */
final readonly class MediaRenditions implements DerivedFiles
{
    public function __construct(
        private RenditionStore $store,
    ) {
    }

    #[Override]
    public function deleteFor(string $mediaId): void
    {
        $this->store->delete($mediaId);
    }
}
