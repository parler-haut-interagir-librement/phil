<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Contract;

use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Visibility;

/**
 * Who creates albums, who sees and edits each one; the application decides, by roles, groups or ownership.
 */
interface GalleryPolicy
{
    public function canCreate(string $member): bool;

    /**
     * Whether a member, or an anonymous visitor when null, sees the album without its share link.
     */
    public function canView(Album $album, ?string $viewer): bool;

    public function canEdit(Album $album, string $member): bool;

    /**
     * The visibilities of the albums listed to a viewer, and whose photos their smart albums gather.
     *
     * @return list<Visibility>
     */
    public function visibleTo(?string $viewer): array;
}
