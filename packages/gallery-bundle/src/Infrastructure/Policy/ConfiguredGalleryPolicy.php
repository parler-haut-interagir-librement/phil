<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Policy;

use Override;
use Phil\GalleryBundle\Application\Contract\GalleryPolicy;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Visibility;

/**
 * The policy of the configuration: the editors named edit every album and create them, as every member does when
 * members create albums; an album's owner edits it. A public album is seen by anyone, a members' album by any
 * signed-in member, a private album by its editors alone.
 */
final readonly class ConfiguredGalleryPolicy implements GalleryPolicy
{
    /**
     * @param list<string> $editors
     */
    public function __construct(
        private array $editors = [],
        private bool $membersCreate = false,
    ) {
    }

    #[Override]
    public function canCreate(string $member): bool
    {
        return $this->membersCreate || \in_array($member, $this->editors, true);
    }

    #[Override]
    public function canView(Album $album, ?string $viewer): bool
    {
        return match ($album->visibility()) {
            Visibility::Public => true,
            Visibility::Members => null !== $viewer,
            Visibility::Private => null !== $viewer && $this->canEdit($album, $viewer),
        };
    }

    #[Override]
    public function canEdit(Album $album, string $member): bool
    {
        return $album->owner() === $member || \in_array($member, $this->editors, true);
    }

    #[Override]
    public function visibleTo(?string $viewer): array
    {
        return null === $viewer ? [Visibility::Public] : [Visibility::Public, Visibility::Members];
    }
}
