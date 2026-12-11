<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Contract;

use Phil\GalleryBundle\Domain\Model\Photo;

/**
 * Reads a contribution once it is saved, before an editor sees it: a moderation queue may hold it, or refuse it.
 */
interface ContributionScreen
{
    /**
     * Whether the contribution waits for its approval; false when it is refused, and the gallery then removes it.
     */
    public function admits(Photo $photo, string $member): bool;
}
