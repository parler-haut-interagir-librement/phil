<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Values;

/**
 * What the erasure of an account does to the gallery: the member's contributions still waiting are removed, those
 * shown or hidden forget who added them, and their albums go to the stand-in.
 */
final readonly class GalleryMaintenance
{
    public const string STAND_IN = 'former-member';

    public function __construct(
        private GalleryDesk $desk,
        private string $standIn = self::STAND_IN,
    ) {
        Values::member($standIn);
    }

    public function forgetMember(string $member): void
    {
        $member = Values::member($member);
        $now = $this->desk->now();

        foreach ($this->desk->repository->contributedBy($member) as $photo) {
            if (PhotoStatus::Pending === $photo->status()) {
                $this->desk->repository->remove($photo);
            } else {
                $photo->forgetContributor();
                $this->desk->repository->save($photo);
            }
        }

        foreach ($this->desk->repository->ownedBy($member) as $album) {
            $album->handTo($this->standIn, $now);
            $this->desk->repository->save($album);
        }
    }
}
